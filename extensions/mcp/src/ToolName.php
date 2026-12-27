<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

/**
 * Many clients allow no dots in a tool name, only [a-zA-Z0-9_-] up to 64. Operation names have no hyphen, so a dot becomes
 * one; a name that would not map back to exactly its operation is not offered, so two tools can never share a name.
 */
final class ToolName
{
    public static function of(string $operation): ?string
    {
        $name = str_replace('.', '-', $operation);

        return self::operation($name) === $operation ? $name : null;
    }

    public static function operation(string $name): ?string
    {
        return preg_match('/^(?=.{1,64}$)[a-z][a-z_]*(-[a-z][a-z_]*)+$/D', $name) === 1 ? str_replace('-', '.', $name) : null;
    }
}
