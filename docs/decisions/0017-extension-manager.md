# ADR-0017: The extension manager

Date: 2026-12-27. Status: proposed. Adds to ADR-0015, ADR-0006, ADR-0007 and ADR-0009. ADR-0018 adds routes without a session.

## Context

ADR-0015 left out how the core finds extensions, turns them on and off, and limits them. The activation screen shows what an extension may and may not do, so the core has to keep that (ARC-1, ARC-5, SEC-5, AI-1, AUD-1, DATA-2).

## Decision

- **Installing is trusting.** Composer runs the code of a package as soon as it is installed: its autoload files, and its migrations with the next migration. "Off" limits what it may do through the runner and which of its routes answer, nothing more.
- **Finding.** `Manifest` reads `vendor/composer/installed.php` for packages of the type `openbalans-extension`. Its class `Extension`, in the first PSR-4 namespace and in a file inside that package, implements `Contracts\Extensions\Declaration`: a name and description in Dutch and English, and its capabilities from `Capability`, the four permissions of API-2 and `internet`. What it may not do is the rest, plus people, rights and extensions. Later contracts, for screens, settings or MCP tools, are new interfaces that the same class implements, never new methods on `Declaration`.
- **Off until turned on.** A row in `extensions` means on, with the version and capabilities that were approved, and all administrations or those in `extension_administrations`. Read for every action and request, never cached. Turning on needs the capabilities that the administrator saw, which have to be what it declares now; the screen marks those that are new since the last approval.
- **Wiring.** The core does it all. Migrations, routes, views and translations of every installed extension are registered, without asking the database, so cached routes and workers stay right and the core starts without a database (ARC-5). Routes sit below `/extensions/vendor--name`, in the group `web`, or `openbalans-stateless` for those in `routes/api.php` (ADR-0018), behind `ActThroughExtension`: not found while off, and the trace acts through the extension. `Entrance` takes the extension from the trace and refuses another.
- **Enforcement.** `Requester` can name an extension; trace, jobs and both logs carry it. After `Permissions`, the runner refuses it unless the extension is installed and on, the administration is chosen, the operation has the scope `Administration` and no `needsOwner`, and its permission is declared now and was approved. People, the cap on AI and the person behind it still count. Through an extension, the screen does not count as asked.
- **Another maker.** The vendor is shown and logged next to the author, which anybody can write. A vendor that is not `openbalans` needs `trustsMaker`, or `--trust-maker`.
- **Actions** `extensions.list`, `.view`, `.enable` and `.disable` need `manage_installation`; turning on and off also a fresh sign-in, turning on also confirmation. Turning off works by package, also when it is no longer installed. The system may run them in the commands `openbalans:extensions`, `openbalans:enable-extension` and `openbalans:disable-extension`. A system request through a command outside an administration counts as asked and fresh: the command asks, and whoever runs it is on the server. Their kind in the security log is `extension`, kept like `access`.
- **Screen.** Turning on is a page of its own under `/admin`, never a switch. Its form, protected by the CSRF token, sends the capabilities it showed; `capabilities_changed` refuses any difference. That is the confirmation bound to action and input of ADR-0006. Names of actions with a prefix of the core, such as `extensions.`, are reserved for classes in `Openbalans\Core\`, so an extension cannot pass for one.

## Consequences

- An extension is PHP in the same process. These limits bind what goes through the runner and its routes, not code that goes around them; hence the trust in another maker. ARC-1 is checked in the source of `extensions/` only.
- `internet` is declared but not enforced until SEC-10. A vendor proves nothing outside Packagist.
- Reading includes the names of members. An architecture test keeps every change to members behind `needsOwner`.
- Views and translations of an extension that is off are registered too, under its own namespace. The core does not use them, and its routes are not found while it is off; its code is installed anyway. ADR-0019 changed this from enabled ones only.

## Alternatives

- **On until turned off, as in Kopling:** access without anybody choosing it.
- **The check inside `Permissions`:** a replaced implementation, as in tests, could forget it.
- **Separate actions for the system:** two classes for one operation (ARC-2).
