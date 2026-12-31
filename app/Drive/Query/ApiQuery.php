<?php

namespace App\Drive\Query;

use App\Drive\DriveException;
use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The query language of files.list in the Google Drive API, such as
 *     name contains 'plan' and (mimeType = 'application/pdf' or starred = true) and trashed = false
 *
 *     either   = both ("or" both)*
 *     both     = one ("and" one)*
 *     one      = "not" one | "(" either ")" | value "in" field | field operator value
 */
class ApiQuery
{
    /** @var array<int, array{0: string, 1: string}> kind and text */
    private array $tokens = [];

    private int $at = 0;

    private function __construct(private readonly User $user) {}

    /** @param Builder<Node> $query */
    public static function apply(Builder $query, string $q, User $user): void
    {
        $self = new self($user);
        $self->scan($q);
        if ($self->tokens === []) {
            return;
        }

        $condition = $self->either();
        if ($self->at < count($self->tokens)) {
            $self->fail();
        }
        $query->where($condition);
    }

    private function scan(string $q): void
    {
        $pattern = "/\\s*(?:(?<text>'(?:[^'\\\\]|\\\\.)*')|(?<operator><=|>=|!=|=|<|>)|(?<bracket>[()])|(?<word>[A-Za-z][A-Za-z.]*)|(?<rest>\\S))/u";
        preg_match_all($pattern, $q, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            foreach (['text', 'operator', 'bracket', 'word', 'rest'] as $kind) {
                if (($match[$kind] ?? null) !== null) {
                    $this->tokens[] = [$kind, $kind === 'text' ? (string) preg_replace('/\\\\(.)/u', '$1', mb_substr($match[$kind], 1, -1)) : $match[$kind]];
                }
            }
        }
    }

    private function either(): callable
    {
        $parts = [$this->both()];
        while ($this->takeWord('or')) {
            $parts[] = $this->both();
        }

        return fn (Builder $q) => array_walk($parts, fn (callable $part) => $q->orWhere($part));
    }

    private function both(): callable
    {
        $parts = [$this->one()];
        while ($this->takeWord('and')) {
            $parts[] = $this->one();
        }

        return fn (Builder $q) => array_walk($parts, fn (callable $part) => $q->where($part));
    }

    private function one(): callable
    {
        if ($this->takeWord('not')) {
            $inner = $this->one();

            return fn (Builder $q) => $q->whereNot($inner);
        }

        [$kind, $text] = $this->take();
        if ($kind === 'bracket' && $text === '(') {
            $inner = $this->either();
            if ($this->take() !== ['bracket', ')']) {
                $this->fail();
            }

            return $inner;
        }
        if ($kind === 'text') {
            if (! $this->takeWord('in')) {
                $this->fail();
            }

            return $this->member($text, $this->take()[1]);
        }
        if ($kind === 'word') {
            $operator = $this->take();
            if ($operator[1] === 'has') {
                $this->fail(); // properties are stored, but cannot be searched
            }

            return $this->compare($text, $operator[1], $this->take());
        }

        $this->fail();
    }

    private function member(string $value, string $field): callable
    {
        return match ($field) {
            'parents' => $value === 'root'
                ? fn (Builder $q) => $q->whereNull('nodes.parent_id')->where('nodes.owner_id', $this->user->id)
                : fn (Builder $q) => $q->where('nodes.parent_id', $value),
            'owners' => fn (Builder $q) => Conditions::ownedBy($q, $this->user, $value),
            'writers', 'readers' => fn (Builder $q) => $q->where(fn (Builder $q) => $q->where(fn (Builder $q) => Conditions::ownedBy($q, $this->user, $value))
                ->orWhereHas('permissions', fn ($p) => $p->when($field === 'writers', fn ($p) => $p->where('role', 'writer'))
                    ->whereIn('user_id', User::query()->select('id')->where('email', $value === 'me' ? $this->user->email : mb_strtolower($value))))),
            default => $this->fail(),
        };
    }

    /** @param array{0: string, 1: string} $value */
    private function compare(string $field, string $operator, array $value): callable
    {
        [$kind, $text] = $value;

        if (in_array($field, ['trashed', 'starred', 'sharedWithMe'], true)) {
            if ($kind !== 'word' || ! in_array($text, ['true', 'false'], true) || ! in_array($operator, ['=', '!='], true)) {
                $this->fail();
            }
            $wanted = ($text === 'true') === ($operator === '=');
            $is = match ($field) {
                'trashed' => fn (Builder $q) => $q->whereNotNull('nodes.trashed_at'),
                'starred' => fn (Builder $q) => Conditions::starredBy($q, $this->user),
                'sharedWithMe' => fn (Builder $q) => Conditions::sharedWith($q, $this->user),
            };

            return $wanted ? $is : fn (Builder $q) => $q->whereNot($is);
        }
        if ($kind !== 'text') {
            $this->fail();
        }

        if (in_array($field, ['modifiedTime', 'createdTime', 'viewedByMeTime'], true) && in_array($operator, ['<', '<=', '=', '!=', '>', '>='], true)) {
            try {
                $time = Carbon::parse($text)->utc();
            } catch (Throwable) {
                $this->fail();
            }

            return $field === 'viewedByMeTime'
                ? fn (Builder $q) => $q->whereExists(fn ($v) => $v->from('views')->whereColumn('views.node_id', 'nodes.id')->where('views.user_id', $this->user->id)->where('views.at', $operator, $time))
                : fn (Builder $q) => $q->where($field === 'modifiedTime' ? 'nodes.modified_at' : 'nodes.created_at', $operator, $time);
        }

        return match ([$field, $operator]) {
            ['name', '='], ['title', '='] => fn (Builder $q) => $q->where('nodes.name', $text),
            ['name', '!='] => fn (Builder $q) => $q->where('nodes.name', '!=', $text),
            // As in Google Drive, "contains" on a name looks at the beginnings of words only.
            ['name', 'contains'], ['title', 'contains'] => fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('nodes.name', Conditions::escape($text).'%')
                ->orWhereLike('nodes.name', '% '.Conditions::escape($text).'%')
                ->orWhereLike('nodes.name', '%-'.Conditions::escape($text).'%')
                ->orWhereLike('nodes.name', '%.'.Conditions::escape($text).'%')
                ->orWhereLike('nodes.name', '%\\_'.Conditions::escape($text).'%')),
            ['mimeType', '='] => fn (Builder $q) => $q->where('nodes.mime', $text),
            ['mimeType', '!='] => fn (Builder $q) => $q->where('nodes.mime', '!=', $text),
            ['mimeType', 'contains'] => fn (Builder $q) => $q->whereLike('nodes.mime', Conditions::escape($text).'%'),
            ['fullText', 'contains'] => fn (Builder $q) => Conditions::anywhereHas($q, trim($text, '"')),
            default => $this->fail(),
        };
    }

    /** @return array{0: string, 1: string} */
    private function take(): array
    {
        return $this->tokens[$this->at++] ?? $this->fail();
    }

    private function takeWord(string $word): bool
    {
        if (($this->tokens[$this->at] ?? null) === ['word', $word]) {
            $this->at++;

            return true;
        }

        return false;
    }

    private function fail(): never
    {
        throw new DriveException('Invalid Value', 400, 'invalid');
    }
}
