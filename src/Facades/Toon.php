<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Facades;

use DigitalCoreHub\Toon\ToonManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static string encode(mixed $data, array<string, mixed> $options = [])
 * @method static mixed decode(string $toon, array<string, mixed> $options = [])
 * @method static mixed tryDecode(string $toon, mixed $default = null, array<string, mixed> $options = [])
 * @method static bool validate(string $toon, array<string, mixed> $options = [])
 * @method static string|null errorFor(string $toon, array<string, mixed> $options = [])
 * @method static string fromJsonString(string $json, array<string, mixed> $options = [])
 * @method static string toJson(string $toon, int $flags = 0, array<string, mixed> $options = [])
 * @method static \DigitalCoreHub\Toon\ToonBuilder from(mixed $data)
 * @method static \DigitalCoreHub\Toon\ToonBuilder fromJson(string $json)
 * @method static \DigitalCoreHub\Toon\ToonBuilder fromArray(array<array-key, mixed> $array)
 * @method static \DigitalCoreHub\Toon\ToonBuilder fromToon(string $toon)
 * @method static string store(string $path, mixed $data, string|null $disk = null, array<string, mixed> $options = [])
 * @method static mixed retrieve(string $path, string|null $disk = null, array<string, mixed> $options = [])
 * @method static bool exists(string $path, string|null $disk = null)
 * @method static bool delete(string $path, string|null $disk = null)
 * @method static string toFile(string $path, mixed $data, array<string, mixed> $options = [])
 * @method static mixed fromFile(string $path, array<string, mixed> $options = [])
 * @method static \Illuminate\Http\Response response(mixed $data, int $status = 200, array<string, string> $headers = [], array<string, mixed> $options = [])
 * @method static \Symfony\Component\HttpFoundation\StreamedResponse download(string $filename, mixed $data, array<string, string> $headers = [], array<string, mixed> $options = [])
 * @method static string contentType()
 *
 * @see ToonManager
 */
class Toon extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ToonManager::class;
    }
}
