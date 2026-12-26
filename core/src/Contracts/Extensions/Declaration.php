<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Extensions;

/**
 * What an extension is and what it may do. Its package has the Composer type "openbalans-extension", and this class is
 * "Extension" in the first PSR-4 namespace of that package. The core makes it without arguments, and does all the wiring
 * of Laravel itself:
 *
 *     final class Extension implements Declaration
 *     {
 *         public function name(): array { return ['nl' => 'Bankkoppeling', 'en' => 'Bank link']; }
 *         public function description(): array { return ['nl' => 'Haalt bankregels op.', 'en' => 'Fetches bank lines.']; }
 *         public function capabilities(): array { return [Capability::Read, Capability::Propose, Capability::Internet]; }
 *     }
 *
 * An installed extension is off until an administrator turns it on, for all administrations or chosen ones. What it does
 * through the runner then stays within the capabilities that the administrator approved, and within what the person behind
 * it may do. It never changes people, rights or other extensions.
 */
interface Declaration
{
    /**
     * Shown before the extension is on, when its own translations are not loaded yet.
     *
     * @return array{nl: non-empty-string, en: non-empty-string} at most 100 characters each
     */
    public function name(): array;

    /** @return array{nl: non-empty-string, en: non-empty-string} at most 500 characters each */
    public function description(): array;

    /** @return list<Capability> each one at most once */
    public function capabilities(): array;
}
