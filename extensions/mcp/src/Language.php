<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

use Illuminate\Http\Request;

/** Of the request, or Dutch. */
final class Language
{
    /** @return 'nl'|'en' */
    public static function of(Request $request): string
    {
        return $request->getPreferredLanguage(['nl', 'en']) === 'en' ? 'en' : 'nl';
    }
}
