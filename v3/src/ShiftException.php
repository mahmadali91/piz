<?php
declare(strict_types=1);
namespace PIZ\V3;

use RuntimeException;

/** Ошибка учёта с подробным списком проблем (по строкам/сменам). */
final class ShiftException extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(string $message, private array $errors = [])
    {
        parent::__construct($message);
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
