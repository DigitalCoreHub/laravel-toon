<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon;

use DigitalCoreHub\Toon\Debug\ToonCollector;
use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\EncoderOptions;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Laravel-facing Toon instance.
 *
 * Adds filesystem and HTTP conveniences on top of the framework-agnostic
 * {@see Toon} core, so the encoder and decoder stay usable — and unit
 * testable — without a container.
 */
class ToonManager extends Toon
{
    /**
     * @param array<string, mixed> $storage
     * @param array<string, mixed> $http
     * @param array<string, mixed> $logging
     */
    public function __construct(
        EncoderOptions $encoderOptions = new EncoderOptions,
        DecoderOptions $decoderOptions = new DecoderOptions,
        private readonly array $storage = [],
        private readonly array $http = [],
        private readonly array $logging = [],
    ) {
        parent::__construct($encoderOptions, $decoderOptions);
    }

    /**
     * Attach the Debugbar collector. Left null the profiling branches below
     * cost a single null check, so there is no overhead in production.
     */
    public function setCollector(?ToonCollector $collector): void
    {
        $this->collector = $collector;
    }

    private ?ToonCollector $collector = null;

    public function encode(mixed $data, array $options = []): string
    {
        if ($this->collector === null) {
            return parent::encode($data, $options);
        }

        $start = hrtime(true);
        $result = parent::encode($data, $options);
        $json = json_encode($data);

        $this->collector->recordEncode(
            $result,
            (hrtime(true) - $start) / 1_000_000,
            $json === false ? null : strlen($json),
        );

        return $result;
    }

    public function decode(string $toon, array $options = []): mixed
    {
        if ($this->collector === null) {
            return parent::decode($toon, $options);
        }

        $start = hrtime(true);
        $result = parent::decode($toon, $options);
        $this->collector->recordDecode($toon, (hrtime(true) - $start) / 1_000_000);

        return $result;
    }

    /**
     * Write a value to the log as TOON.
     *
     * Replaces 0.x's `Log::toon()`, which could never work: neither LogManager
     * nor Facade is Macroable, so the macro was silently never registered.
     */
    public function log(mixed $data, ?string $level = null, ?string $channel = null): void
    {
        /** @var string $level */
        $level = $level ?? $this->logging['level'] ?? 'debug';
        $channel ??= $this->logging['channel'] ?? null;

        $logger = is_string($channel) && $channel !== '' ? Log::channel($channel) : Log::getFacadeRoot();

        $logger->log($level, "TOON:\n".$this->encode($data));
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        /** @var array<string, mixed> $encoder */
        $encoder = $config['encoder'] ?? [];
        /** @var array<string, mixed> $decoder */
        $decoder = $config['decoder'] ?? [];
        /** @var array<string, mixed> $storage */
        $storage = $config['storage'] ?? [];
        /** @var array<string, mixed> $http */
        $http = $config['http'] ?? [];
        /** @var array<string, mixed> $logging */
        $logging = $config['logging'] ?? [];

        return new self(
            EncoderOptions::make($encoder),
            DecoderOptions::make($decoder),
            $storage,
            $http,
            $logging,
        );
    }

    // ---------------------------------------------------------------------
    // Filesystem
    // ---------------------------------------------------------------------

    /**
     * Encode $data and write it to a Laravel disk.
     *
     * @param array<string, mixed> $options
     * @return string The path the file was written to.
     */
    public function store(string $path, mixed $data, ?string $disk = null, array $options = []): string
    {
        $path = $this->qualifyPath($path);

        Storage::disk($disk ?? $this->storageConfig('disk'))->put($path, $this->encode($data, $options));

        return $path;
    }

    /**
     * Read and decode a TOON file from a Laravel disk.
     *
     * @param array<string, mixed> $options
     */
    public function retrieve(string $path, ?string $disk = null, array $options = []): mixed
    {
        $path = $this->qualifyPath($path);
        $contents = Storage::disk($disk ?? $this->storageConfig('disk'))->get($path);

        if ($contents === null) {
            throw new ToonDecodeException("TOON file not found: {$path}");
        }

        return $this->decode($contents, $options);
    }

    public function exists(string $path, ?string $disk = null): bool
    {
        return Storage::disk($disk ?? $this->storageConfig('disk'))->exists($this->qualifyPath($path));
    }

    public function delete(string $path, ?string $disk = null): bool
    {
        return Storage::disk($disk ?? $this->storageConfig('disk'))->delete($this->qualifyPath($path));
    }

    /**
     * Encode $data straight to a local filesystem path (no disk involved).
     *
     * @param array<string, mixed> $options
     */
    public function toFile(string $path, mixed $data, array $options = []): string
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0o755, true) && ! is_dir($directory)) {
            throw new ToonDecodeException("Could not create directory: {$directory}");
        }

        file_put_contents($path, $this->encode($data, $options)."\n");

        return $path;
    }

    /**
     * Read and decode a TOON file from the local filesystem.
     *
     * @param array<string, mixed> $options
     */
    public function fromFile(string $path, array $options = []): mixed
    {
        if (! is_file($path)) {
            throw new ToonDecodeException("TOON file not found: {$path}");
        }

        return $this->decode((string) file_get_contents($path), $options);
    }

    // ---------------------------------------------------------------------
    // HTTP
    // ---------------------------------------------------------------------

    /**
     * A `text/toon` response carrying the encoded value.
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $options
     */
    public function response(mixed $data, int $status = 200, array $headers = [], array $options = []): Response
    {
        return new Response(
            $this->encode($data, $options),
            $status,
            $headers + ['Content-Type' => $this->contentType()],
        );
    }

    /**
     * A downloadable `.toon` attachment.
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $options
     */
    public function download(string $filename, mixed $data, array $headers = [], array $options = []): StreamedResponse
    {
        $filename = $this->withExtension($filename);
        $content = $this->encode($data, $options);

        return new StreamedResponse(
            static function () use ($content): void {
                echo $content;
            },
            200,
            $headers + [
                'Content-Type' => $this->contentType(),
                'Content-Disposition' => sprintf('attachment; filename="%s"', addslashes($filename)),
            ],
        );
    }

    public function contentType(): string
    {
        /** @var string $type */
        $type = $this->http['content_type'] ?? 'text/toon';
        // array_key_exists, ?? degil: config'e acikca null yazan biri charset
        // parametresini kaldirmak istiyordur, ?? bunu sessizce utf-8'e cevirir.
        /** @var string|null $charset */
        $charset = array_key_exists('charset', $this->http)
            ? (is_string($this->http['charset']) ? $this->http['charset'] : null)
            : 'utf-8';

        // TOON her zaman UTF-8; charset parametresi bilgi amaçlı ekleniyor (SPEC §17).
        return $charset === null || $charset === '' ? $type : "{$type}; charset={$charset}";
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function qualifyPath(string $path): string
    {
        $path = $this->withExtension($path);

        /** @var string $directory */
        $directory = $this->storageConfig('directory') ?? '';

        // Baştaki "/" kullanıcının kök dizinden yazmak istediğini gösteriyor,
        // varsayılan klasör bu durumda uygulanmıyor.
        if ($directory === '' || str_starts_with($path, '/')) {
            return ltrim($path, '/');
        }

        return rtrim($directory, '/').'/'.$path;
    }

    private function withExtension(string $path): string
    {
        /** @var string $extension */
        $extension = $this->storageConfig('extension') ?? 'toon';

        return str_ends_with($path, ".{$extension}") ? $path : "{$path}.{$extension}";
    }

    private function storageConfig(string $key): ?string
    {
        $value = $this->storage[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
