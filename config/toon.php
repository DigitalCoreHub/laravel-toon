<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Encoder
    |--------------------------------------------------------------------------
    |
    | Options the TOON specification defines for encoders (SPEC §13).
    |
    | indent_size  Spaces per indentation level. The spec default is 2 and
    |              changing it only affects readability, never structure.
    |
    | delimiter    Character separating field names, inline array values and
    |              table cells: "comma" (default), "tab" or "pipe". Tab and
    |              pipe cost fewer tokens on some tokenizers; comma is the
    |              safest interchange default.
    |
    */

    'encoder' => [
        'indent_size' => 2,
        'delimiter' => 'comma',
    ],

    /*
    |--------------------------------------------------------------------------
    | Decoder
    |--------------------------------------------------------------------------
    |
    | strict       Enforce the full SPEC §14 checklist: declared array lengths,
    |              row widths, indentation, duplicate keys and trailing content.
    |              Leave this on — it is what makes TOON able to detect an LLM
    |              truncating or hallucinating a row.
    |
    | associative  Decode JSON objects as PHP associative arrays. Set to false
    |              to receive stdClass instead, which is the only shape that
    |              distinguishes an empty object from an empty array and keeps
    |              integer-like keys as strings.
    |
    | max_depth    Nesting limit. Guards the stack against hostile input.
    |
    */

    'decoder' => [
        'indent_size' => 2,
        'strict' => true,
        'associative' => true,
        'max_depth' => 512,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    |
    | Used by `response()->toon()` and `Toon::download()`. `text/toon` is the
    | provisional media type from SPEC §17; TOON is always UTF-8.
    |
    */

    'http' => [
        'content_type' => 'text/toon',
        'charset' => 'utf-8',

        // Return TOON instead of JSON when the client sends `Accept: text/toon`.
        // Applied by the ToonNegotiation middleware when you register it.
        'negotiate' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Defaults for Toon::store() / Toon::retrieve(). A null disk falls back to
    | the application's default filesystem disk.
    |
    */

    'storage' => [
        'disk' => null,
        'directory' => 'toon',
        'extension' => 'toon',
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Channel used by the Log::toon() macro. Null uses the default channel.
    |
    */

    'logging' => [
        'channel' => null,
        'level' => 'debug',
    ],

    /*
    |--------------------------------------------------------------------------
    | Debugbar
    |--------------------------------------------------------------------------
    |
    | Adds a TOON tab listing every encode/decode with its duration and the
    | token savings versus JSON. Only active when barryvdh/laravel-debugbar is
    | installed and the app is in debug mode.
    |
    */

    'debugbar' => [
        'enabled' => true,
    ],

];
