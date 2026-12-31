<?php

namespace App\Drive;

/** What somebody may do with an item. The names are those of the Google Drive API. */
enum Role: string
{
    case Reader = 'reader';
    case Commenter = 'commenter';
    case Writer = 'writer';
    case Owner = 'owner';

    public function rank(): int
    {
        return match ($this) {
            self::Reader => 1,
            self::Commenter => 2,
            self::Writer => 3,
            self::Owner => 4,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    public static function higher(?self $a, ?self $b): ?self
    {
        return ($a?->rank() ?? 0) >= ($b?->rank() ?? 0) ? $a : $b;
    }
}
