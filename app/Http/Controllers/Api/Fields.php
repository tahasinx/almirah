<?php

namespace App\Http\Controllers\Api;

use App\Drive\DriveException;

/** The "fields" parameter of Google: which parts of an answer to send, such as "nextPageToken, files(id, owners/emailAddress)". */
final class Fields
{
    /** @param array<string, self|true> $wanted true for "all of it" */
    private function __construct(private readonly array $wanted) {}

    public static function parse(string $mask): self
    {
        $at = 0;
        $fields = self::group(str_replace(' ', '', $mask), $at, 0);
        if ($at < strlen(str_replace(' ', '', $mask))) {
            throw new DriveException("Invalid field selection $mask", 400, 'invalidParameter');
        }

        return $fields;
    }

    private static function group(string $text, int &$at, int $depth): self
    {
        $wanted = [];
        do {
            if (! preg_match('/\G(\*|[A-Za-z0-9_.-]+)/', $text, $match, 0, $at) || $depth > 10) {
                throw new DriveException("Invalid field selection $text", 400, 'invalidParameter');
            }
            $at += strlen($match[1]);
            $below = true;
            if (($text[$at] ?? '') === '(') {
                $at++;
                $below = self::group($text, $at, $depth + 1);
                if (($text[$at] ?? '') !== ')') {
                    throw new DriveException("Invalid field selection $text", 400, 'invalidParameter');
                }
                $at++;
            } elseif (($text[$at] ?? '') === '/') {
                $at++;
                $below = self::single($text, $at, $depth + 1);
            }
            $old = $wanted[$match[1]] ?? null;
            $wanted[$match[1]] = $old instanceof self && $below instanceof self ? new self([...$old->wanted, ...$below->wanted]) : ($old === true ? true : $below);
        } while (($text[$at] ?? '') === ',' && ++$at);

        return new self($wanted);
    }

    private static function single(string $text, int &$at, int $depth): self
    {
        if (! preg_match('/\G(\*|[A-Za-z0-9_.-]+)/', $text, $match, 0, $at) || $depth > 10) {
            throw new DriveException("Invalid field selection $text", 400, 'invalidParameter');
        }
        $at += strlen($match[1]);
        if (in_array($text[$at] ?? '', ['/', '('], true)) {
            $open = $text[$at] === '(';
            $at++;
            $below = $open ? self::group($text, $at, $depth + 1) : self::single($text, $at, $depth + 1);
            if ($open) {
                $at++;
            }

            return new self([$match[1] => $below]);
        }

        return new self([$match[1] => true]);
    }

    public function wants(string $field): bool
    {
        return isset($this->wanted['*']) || isset($this->wanted[$field]);
    }

    public function below(string $field): ?self
    {
        $below = $this->wanted[$field] ?? null;

        return $below instanceof self ? $below : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function of(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(fn ($one) => is_array($one) ? $this->of($one) : $one, $data);
        }

        $out = [];
        foreach ($data as $key => $value) {
            $below = $this->wanted[$key] ?? $this->wanted['*'] ?? null;
            if ($below !== null) {
                $out[$key] = $below instanceof self && is_array($value) ? $below->of($value) : $value;
            }
        }

        return $out;
    }
}
