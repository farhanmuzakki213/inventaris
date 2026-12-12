<?php

namespace App\Services;

use App\Enums\EvidenceMediaType;
use App\Enums\MovementType;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\MovementEvidence;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class StockMovementService
{
    /**
     * Record a stock IN or OUT movement atomically along with its media evidences and GPS metadata.
     *
     * @param  array{
     *     location_id: int,
     *     item_id: int,
     *     type: MovementType|string,
     *     quantity: numeric-string|int|float,
     *     notes?: string|null,
     *     captured_latitude: numeric-string|int|float,
     *     captured_longitude: numeric-string|int|float,
     *     location_accuracy_m?: float|int|null,
     *     captured_at: \DateTimeInterface|string,
     *     photos: array<int, UploadedFile>,
     *     video?: UploadedFile|null,
     * }  $payload
     * @return array{movement: StockMovement, stock: ItemStock}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function record(User $user, array $payload): array
    {
        if (! $user->can('movements.create')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mencatat transaksi stok.');
        }

        $locationId = (int) $payload['location_id'];
        $itemId = (int) $payload['item_id'];

        if (! $user->hasAccessToLocation($locationId, onlyActive: true)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke lokasi aktif yang dipilih.');
        }

        $type = $payload['type'] instanceof MovementType
            ? $payload['type']
            : MovementType::from((string) $payload['type']);

        $quantity = $this->normalizeDecimal((string) $payload['quantity']);
        if (bccomp($quantity, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah barang harus lebih besar dari 0.',
            ]);
        }

        $photos = array_values(array_filter(
            $payload['photos'] ?? [],
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));

        if ($photos === []) {
            throw ValidationException::withMessages([
                'photos' => 'Minimal 1 foto bukti wajib dilampirkan.',
            ]);
        }

        $video = ($payload['video'] ?? null) instanceof UploadedFile ? $payload['video'] : null;

        if (! Item::query()->whereKey($itemId)->exists()) {
            throw ValidationException::withMessages([
                'item_id' => 'Barang yang dipilih tidak ditemukan.',
            ]);
        }

        if (! is_numeric($payload['captured_latitude'] ?? null) || (float) $payload['captured_latitude'] < -90 || (float) $payload['captured_latitude'] > 90) {
            throw ValidationException::withMessages([
                'capturedLatitude' => 'Koordinat latitude GPS tidak valid.',
            ]);
        }

        if (! is_numeric($payload['captured_longitude'] ?? null) || (float) $payload['captured_longitude'] < -180 || (float) $payload['captured_longitude'] > 180) {
            throw ValidationException::withMessages([
                'capturedLongitude' => 'Koordinat longitude GPS tidak valid.',
            ]);
        }

        $capturedLatitude = number_format((float) $payload['captured_latitude'], 8, '.', '');
        $capturedLongitude = number_format((float) $payload['captured_longitude'], 8, '.', '');
        $accuracy = isset($payload['location_accuracy_m']) && $payload['location_accuracy_m'] !== '' && is_numeric($payload['location_accuracy_m'])
            ? max(0.0, (float) $payload['location_accuracy_m'])
            : null;
        $capturedAt = CarbonImmutable::parse($payload['captured_at']);

        $storedPaths = [];

        try {
            return DB::transaction(function () use (
                $user,
                $locationId,
                $itemId,
                $type,
                $quantity,
                $payload,
                $capturedLatitude,
                $capturedLongitude,
                $accuracy,
                $capturedAt,
                $photos,
                $video,
                &$storedPaths,
            ): array {
                $stock = $this->lockOrInitializeStock($locationId, $itemId, $type);

                $currentQuantity = $this->normalizeDecimal((string) $stock->quantity);

                if ($type === MovementType::OUT && bccomp($currentQuantity, $quantity, 2) < 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Jumlah keluar melebihi stok tersedia saat ini ('
                            .number_format((float) $currentQuantity, 2, ',', '.')
                            .').',
                    ]);
                }

                $stock->quantity = $type === MovementType::IN
                    ? bcadd($currentQuantity, $quantity, 2)
                    : bcsub($currentQuantity, $quantity, 2);
                $stock->save();

                $referenceNumber = $this->generateUniqueReferenceNumber();
                $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : '';

                $movement = StockMovement::create([
                    'reference_number' => $referenceNumber,
                    'location_id' => $locationId,
                    'item_id' => $itemId,
                    'user_id' => $user->id,
                    'type' => $type,
                    'quantity' => $quantity,
                    'notes' => $notes !== '' ? $notes : null,
                    'captured_latitude' => $capturedLatitude,
                    'captured_longitude' => $capturedLongitude,
                    'location_accuracy_m' => $accuracy,
                    'captured_at' => $capturedAt,
                ]);

                $directory = sprintf('evidences/%s/%s', now()->format('Y/m'), $referenceNumber);

                foreach ($photos as $photo) {
                    $storedPaths[] = $this->storeEvidence(
                        $movement,
                        $photo,
                        EvidenceMediaType::Image,
                        $directory,
                        'jpg',
                        'image/jpeg',
                    );
                }

                if ($video !== null) {
                    $storedPaths[] = $this->storeEvidence(
                        $movement,
                        $video,
                        EvidenceMediaType::Video,
                        $directory,
                        'mp4',
                        'video/mp4',
                    );
                }

                return [
                    'movement' => $movement->load(['location', 'item', 'user', 'evidences']),
                    'stock' => $stock->fresh(),
                ];
            }, attempts: 3);
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('public')->delete($storedPaths);
            }

            throw $exception;
        }
    }

    /**
     * Lock an existing ItemStock row or safely initialize one for IN movements.
     *
     * @throws ValidationException
     */
    protected function lockOrInitializeStock(int $locationId, int $itemId, MovementType $type): ItemStock
    {
        $stock = ItemStock::query()
            ->where('location_id', $locationId)
            ->where('item_id', $itemId)
            ->lockForUpdate()
            ->first();

        if ($stock !== null) {
            return $stock;
        }

        if ($type === MovementType::OUT) {
            throw ValidationException::withMessages([
                'quantity' => 'Stok barang di lokasi ini masih 0,00. Transaksi keluar tidak dapat diproses.',
            ]);
        }

        // Use a nested transaction (savepoint) so a concurrent insert conflict does not abort PostgreSQL's outer transaction.
        try {
            DB::transaction(function () use ($locationId, $itemId): void {
                ItemStock::create([
                    'location_id' => $locationId,
                    'item_id' => $itemId,
                    'quantity' => '0.00',
                ]);
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }
        }

        return ItemStock::query()
            ->where('location_id', $locationId)
            ->where('item_id', $itemId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Persist an uploaded evidence file to the public disk and create its database row.
     */
    protected function storeEvidence(
        StockMovement $movement,
        UploadedFile $file,
        EvidenceMediaType $mediaType,
        string $directory,
        string $fallbackExtension,
        string $fallbackMime,
    ): string {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: $fallbackExtension);
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, 'public');

        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Gagal menyimpan berkas bukti ke penyimpanan.');
        }

        MovementEvidence::create([
            'stock_movement_id' => $movement->id,
            'media_type' => $mediaType,
            'file_path' => $storedPath,
            'mime_type' => $file->getMimeType() ?: $file->getClientMimeType() ?: $fallbackMime,
            'file_size_bytes' => (int) ($file->getSize() ?: 0),
        ]);

        return $storedPath;
    }

    /**
     * Generate a unique, human-readable movement reference number.
     */
    protected function generateUniqueReferenceNumber(): string
    {
        $dateSegment = now()->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('Ymd');

        do {
            $reference = 'MOV-'.$dateSegment.'-'.Str::upper(Str::random(6));
        } while (StockMovement::query()->where('reference_number', $reference)->exists());

        return $reference;
    }

    /**
     * Normalize numeric input to a 2-decimal string for bcmath operations.
     */
    protected function normalizeDecimal(string $value): string
    {
        $trimmed = trim($value);

        if (! is_numeric($trimmed)) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah barang harus berupa angka yang valid.',
            ]);
        }

        return bcadd($trimmed, '0', 2);
    }

    /**
     * Detect SQLSTATE unique constraint violations across PostgreSQL and SQLite.
     */
    protected function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return in_array($sqlState, ['23505', '23000'], true);
    }
}
