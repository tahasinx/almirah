<?php

namespace App\Drive;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Something the person can understand and act on. The message is a key of the translations. */
class DriveException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(string $message, public readonly int $status = 422, public readonly string $reason = 'invalid', public readonly array $values = [])
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('This item does not exist, or you have no access to it.', 404, 'notFound');
    }

    public static function forbidden(): self
    {
        return new self('You are not allowed to do this.', 403, 'insufficientFilePermissions');
    }

    public function text(): string
    {
        return __($this->getMessage(), $this->values);
    }

    public function report(): bool
    {
        return true; // nothing to log: this is an answer, not a fault
    }

    public function render(Request $request): Response
    {
        if ($request->is('drive/*', 'upload/*')) {
            return response()->json(['error' => [
                'code' => $this->status,
                'message' => $this->text(),
                'errors' => [['domain' => 'global', 'reason' => $this->reason, 'message' => $this->text()]],
            ]], $this->status);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->text(), 'reason' => $this->reason], $this->status);
        }

        return response('', $this->status); // the page for it is chosen in bootstrap/app.php
    }
}
