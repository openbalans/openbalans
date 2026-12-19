<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <title>Script policy trial</title>
</head>
<body>
    <main id="region">
        @fragment('amount')
            <form method="post" action="/trial/scripts" hx-post="/trial/scripts" hx-target="#region" hx-nonce="{{ Vite::cspNonce() }}">
                <label for="amount">Amount</label>
                <ob-amount-input>
                    <input id="amount" name="amount" type="text" inputmode="decimal" autocomplete="off" value="{{ $amount }}">
                </ob-amount-input>
                <button>Submit</button>
                <output id="cents">{{ $result }}</output>
            </form>
        @endfragment
    </main>
    <button id="swap" hx-get="/trial/scripts" hx-target="#region" hx-nonce="{{ Vite::cspNonce() }}">Swap</button>
    <button id="morph" hx-get="/trial/scripts" hx-target="#region" hx-swap="innerMorph" hx-nonce="{{ Vite::cspNonce() }}">Morph</button>
    <button id="write" hx-post="/trial/scripts" hx-target="#region" hx-nonce="{{ Vite::cspNonce() }}">Write</button>
</body>
</html>
