<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions;

/** In characters, for the text in the input of actions. The columns and XAF take no more. */
final class MaxLength
{
    /** A uuid. */
    public const int ID = 36;

    public const int CODE = 35;

    public const int NAME = 255;

    /** YYYY-MM-DD. */
    public const int DATE = 10;
}
