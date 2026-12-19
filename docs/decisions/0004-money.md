# ADR-0004: Own money type

Date: 2026-12-19. Status: proposed. Rules: LED-3, LED-4, prepares LED-5.

## Decision

`Openbalans\Contracts\Money` holds `Money`, `Decimal`, `Currency` and `ExchangeRate`, built on PHP's `RoundingMode` and `ext-bcmath`, which every installation needs. The tests check the results against `ext-gmp`; only development needs that.

- **Amounts** are 64-bit integers in minor units. A result that does not fit throws. Floats as amounts, ratios, rates or factors are refused, also from callers without strict types.
- **Rounding** happens once, on the exact result, with a mode the caller must give. Half away from zero is the commercial default, but never implied.
- **Exchange rates** stay as quoted, such as 1 EUR = 1.0875 USD, with EUR as the unit currency. That is not the base currency of an administration. The currency of the amount decides between multiplying and dividing. A rate is never inverted first, because that rounds twice.
- **VAT out of an inclusive price** and partial payments use `timesFraction()`, not `allocate()`.
- **Allocation** rounds every part towards zero. Minor units left over go to the parts with the largest remainder, and in a tie to the first. Negative amounts mirror positive ones. Negative ratios are refused, as are more than 1,000 equal parts.
- **Parsing** refuses more decimals than the currency has, even zeros: "1.000" may mean a thousand. Numbers have at most 64 characters.
- **Currencies** come from ISO 4217, including the withdrawn BGN, HRK and ANG. A code is never removed and its digits never change, because stored amounts depend on them. A test guards this with a frozen list.
- **JSON** is `{"amount": "-1234.56", "currency": "EUR"}`. A rate is a string too. A string cannot be mistaken for cents and is safe in JavaScript.
- **Errors** never repeat the input, which may hold personal data. Message texts are not part of the contract; exception types are.

## Storage

- An amount is a big integer, with the currency code and its minor unit digits. `Currency::fromStorage()` trusts the stored digits. Read amounts and sums through `Decimal::of()->toInt()`, because some databases return them as text.
- A rate or unit price is stored as text, through a cast. A decimal column is a float on SQLite. The task that adds the first table tests the round trip on all five databases.
- Caches, jobs and events carry plain values: the amount, the currency code and its digits. The objects refuse serialization, because unserializing skips their checks.

## Consequences

Extensions get the same type without an extra package. We maintain the currency list ourselves, from the sources named in `data/currencies.php`.

## Alternatives

`brick/money` and `moneyphp/money` are solid, but their types would become part of our public contract (ARC-3), so their major versions would break extensions. They also do more than the ledger needs.
