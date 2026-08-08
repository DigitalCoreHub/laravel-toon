<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\ToonManager;

if (! function_exists('toon')) {
    /**
     * Resolve the Toon manager, or encode a value straight away.
     *
     * @param array<string, mixed> $options
     */
    function toon(mixed $data = null, array $options = []): ToonManager|string
    {
        /** @var ToonManager $manager */
        $manager = app('toon');

        return func_num_args() === 0 ? $manager : $manager->encode($data, $options);
    }
}

if (! function_exists('toon_encode')) {
    /**
     * Encode any value to TOON.
     *
     * @param array<string, mixed> $options
     */
    function toon_encode(mixed $data, array $options = []): string
    {
        /** @var ToonManager $manager */
        $manager = app('toon');

        return $manager->encode($data, $options);
    }
}

if (! function_exists('toon_decode')) {
    /**
     * Decode a TOON document.
     *
     * @param array<string, mixed> $options
     */
    function toon_decode(string $toon, array $options = []): mixed
    {
        /** @var ToonManager $manager */
        $manager = app('toon');

        return $manager->decode($toon, $options);
    }
}
