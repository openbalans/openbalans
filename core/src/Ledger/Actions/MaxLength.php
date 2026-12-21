<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions;

/** In characters, for the text in the input of actions. The columns and XAF take no more. */
final class MaxLength
{
    /** A uuid. */
    public const int ID = 36;

    public const int CODE = 35;

    public const int NAME = 255;

    /** YYYY-MM-DD. */
    public const int DATE = 10;

    /** ISO 4217. */
    public const int CURRENCY = 3;

    /** Twelve digits before and after the point. */
    public const int RATE = 25;

    /** Of the type, version or part of a source, a posting rule, or where a rate comes from. */
    public const int SOURCE = 50;

    public const int SOURCE_ID = 100;

    /** A sha256 in hexadecimal. */
    public const int FINGERPRINT = 64;

    /** Lines per entry, not characters. */
    public const int LINES = 500;
}
