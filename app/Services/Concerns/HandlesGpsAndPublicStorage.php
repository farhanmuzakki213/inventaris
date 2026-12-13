<?php

namespace App\Services\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

trait HandlesGpsAndPublicStorage
{
    /**
     * Validate and normalize GPS payload fields.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     latitude: string,
     *     longitude: string,
     *     accuracy_m: float|null,
     *     captured_at: CarbonImmutable,
     * }
     *
     * @throws ValidationException
     */
    protected function validateAndNormalizeGps(array $payload, string $latKey = 'capturedLatitude', string $lngKey = 'capturedLongitude'): array
    {
        $rawLat = $payload['latitude'] ?? $payload['captured_latitude'] ?? null;
        $rawLng = $payload['longitude'] ?? $payload['captured_longitude'] ?? null;
        $rawAcc = $payload['accuracy_m'] ?? $payload['location_accuracy_m'] ?? null;
        $rawCapturedAt = $payload['captured_at'] ?? null;

        if (! is_numeric($rawLat) || (float) $rawLat < -90 || (float) $rawLat > 90) {
            throw ValidationException::withMessages([
                $latKey => 'Koordinat latitude GPS tidak valid.',
            ]);
        }

        if (! is_numeric($rawLng) || (float) $rawLng < -180 || (float) $rawLng > 180) {
            throw ValidationException::withMessages([
                $lngKey => 'Koordinat longitude GPS tidak valid.',
            ]);
        }

        $accuracy = isset($rawAcc) && $rawAcc !== '' && is_numeric($rawAcc)
            ? max(0.0, (float) $rawAcc)
            : null;

        $capturedAt = $rawCapturedAt ? CarbonImmutable::parse($rawCapturedAt) : CarbonImmutable::now();

        return [
            'latitude' => number_format((float) $rawLat, 8, '.', ''),
            'longitude' => number_format((float) $rawLng, 8, '.', ''),
            'accuracy_m' => $accuracy,
            'captured_at' => $capturedAt,
        ];
    }

    /**
     * Store an uploaded file on the public disk with a deterministic UUID filename.
     *
     * @return array{path: string, mime_type: string, size: int}
     */
    protected function storePublicFile(
        UploadedFile $file,
        string $directory,
        string $fallbackExtension,
        string $fallbackMimeType,
    ): array {
        $extension = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?: $fallbackExtension));
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, 'public');

        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Gagal menyimpan berkas ke storage publik.');
        }

        return [
            'path' => $storedPath,
            'mime_type' => $file->getMimeType() ?? $file->getClientMimeType() ?? $fallbackMimeType,
            'size' => (int) ($file->getSize() ?? 0),
        ];
    }

    /**
     * Remove stored files on the public disk when rolling back or replacing media.
     *
     * @param  array<int, string>  $paths
     */
    protected function deletePublicFiles(array $paths): void
    {
        $filtered = array_values(array_filter($paths, fn (mixed $path): bool => is_string($path) && $path !== ''));

        if ($filtered !== []) {
            Storage::disk('public')->delete($filtered);
        }
    }
}
