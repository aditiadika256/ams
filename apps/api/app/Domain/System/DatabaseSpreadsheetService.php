<?php

namespace App\Domain\System;

use App\Models\Branch;
use App\Models\DatabaseMaintenanceLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class DatabaseSpreadsheetService
{
    private const MAX_ROWS = 5000;

    private const PREVIEW_ROWS = 25;

    private const HEADERS = [
        'users' => ['id', 'email', 'name'],
        'branches' => ['id', 'code', 'name', 'address', 'phone', 'email', 'is_active'],
    ];

    public function writeCsv(string $entity, $stream): void
    {
        $headers = $this->headers($entity);
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers, ',', '"', '\\', "\r\n");

        $query = $entity === 'users'
            ? User::query()->select(['id', 'email', 'name'])->orderBy('id')->cursor()
            : Branch::query()->select(['id', 'code', 'name', 'address', 'phone', 'email', 'is_active'])->orderBy('id')->cursor();

        foreach ($query as $record) {
            $values = array_map(fn (string $header): string => $this->safeCsvCell($record->{$header}), $headers);
            fputcsv($stream, $values, ',', '"', '\\', "\r\n");
        }
    }

    public function preview(string $entity, UploadedFile $file, int $userId): array
    {
        $analysis = $this->analyze($entity, $file);
        $this->recordEvent($entity, 'import_preview', 'success', $userId, [
            'total_rows' => $analysis['result']['total_rows'],
            'error_count' => $analysis['result']['error_count'],
        ]);

        return $analysis['result'];
    }

    public function apply(
        string $entity,
        UploadedFile $file,
        string $expectedFileHash,
        string $expectedPreviewToken,
        int $userId,
    ): array {
        $analysis = $this->analyze($entity, $file);
        $result = $analysis['result'];

        if (! hash_equals($expectedFileHash, $result['file_sha256'])) {
            throw new DatabaseSpreadsheetException('File berubah setelah pratinjau. Muat ulang pratinjau sebelum menerapkan.', 409);
        }
        if (! hash_equals($expectedPreviewToken, $result['preview_token'])) {
            throw new DatabaseSpreadsheetException('Data sumber berubah setelah pratinjau. Muat ulang pratinjau sebelum menerapkan.', 409);
        }
        if ($result['error_count'] > 0) {
            throw new DatabaseSpreadsheetException(
                'Perbaiki kesalahan pada baris yang ditampilkan sebelum menerapkan impor.',
                422,
                ['errors' => $result['errors']],
            );
        }

        $updated = DB::transaction(function () use ($entity, $analysis): int {
            $count = 0;
            foreach ($analysis['rows'] as $row) {
                if ($row['changes'] === []) {
                    continue;
                }

                if ($entity === 'users') {
                    $record = User::query()->lockForUpdate()->findOrFail($row['id']);
                    if ($record->email !== $row['email']) {
                        throw new DatabaseSpreadsheetException('Identitas pengguna berubah setelah pratinjau.', 409);
                    }
                } else {
                    $record = Branch::query()->lockForUpdate()->findOrFail($row['id']);
                    if ($record->code !== $row['code']) {
                        throw new DatabaseSpreadsheetException('Identitas cabang berubah setelah pratinjau.', 409);
                    }
                }

                $record->update($row['changes']);
                $count++;
            }

            return $count;
        });

        $this->recordEvent($entity, 'import_apply', 'success', $userId, [
            'total_rows' => $result['total_rows'],
            'updated' => $updated,
        ]);

        return [
            'entity' => $entity,
            'total_rows' => $result['total_rows'],
            'updated' => $updated,
        ];
    }

    public function recordExport(string $entity, int $userId): void
    {
        $this->recordEvent($entity, 'export', 'success', $userId);
    }

    public function recordImportFailure(string $entity, int $userId, string $event, array $details = []): void
    {
        if (! in_array($entity, ['users', 'branches'], true)) {
            return;
        }

        $this->recordEvent($entity, $event, 'failed', $userId, [
            'error_count' => count($details['errors'] ?? []),
        ]);
    }

    private function analyze(string $entity, UploadedFile $file): array
    {
        $headers = $this->headers($entity);
        $filePath = $file->getRealPath();
        $fileHash = hash_file('sha256', $filePath);
        if ($fileHash === false) {
            throw new DatabaseSpreadsheetException('Tidak dapat membaca file spreadsheet.');
        }

        $stream = fopen($filePath, 'rb');
        if ($stream === false) {
            throw new DatabaseSpreadsheetException('Tidak dapat membaca file spreadsheet.');
        }

        try {
            $fileHeaders = fgetcsv($stream, null, ',', '"', '');
            if (! is_array($fileHeaders)) {
                throw new DatabaseSpreadsheetException('File spreadsheet kosong.');
            }
            $fileHeaders[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $fileHeaders[0]);
            if ($fileHeaders !== $headers) {
                throw new DatabaseSpreadsheetException(
                    'Kolom file tidak sesuai template. Unduh template terbaru sebelum mengimpor.',
                    422,
                    ['expected_headers' => $headers],
                );
            }

            $rawRows = [];
            $line = 1;
            while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $line++;
                if ($cells === [null] || collect($cells)->every(fn ($cell): bool => trim((string) $cell) === '')) {
                    continue;
                }
                if (count($rawRows) >= self::MAX_ROWS) {
                    throw new DatabaseSpreadsheetException('Jumlah baris melebihi batas 5.000.');
                }
                if (count($cells) !== count($headers)) {
                    $rawRows[] = ['line' => $line, 'row_error' => 'Jumlah kolom tidak sesuai template.'];

                    continue;
                }

                $rawRows[] = ['line' => $line, ...array_combine($headers, array_map(
                    fn ($cell): string => $this->restoreCsvCell((string) $cell),
                    $cells,
                ))];
            }
        } finally {
            fclose($stream);
        }

        if ($rawRows === []) {
            throw new DatabaseSpreadsheetException('Tidak ada baris data untuk diimpor.');
        }

        $ids = collect($rawRows)
            ->map(fn (array $row): int|false => filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))
            ->filter(fn (int|false $id): bool => $id !== false)
            ->unique()
            ->all();
        $records = $entity === 'users'
            ? User::query()->whereIn('id', $ids)->get(['id', 'email', 'name'])->keyBy('id')
            : Branch::query()->whereIn('id', $ids)->get(['id', 'code', 'name', 'address', 'phone', 'email', 'is_active'])->keyBy('id');

        $errors = [];
        $preview = [];
        $validatedRows = [];
        $snapshot = [];
        $seenIds = [];

        foreach ($rawRows as $row) {
            $rowErrors = [];
            $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (isset($row['row_error'])) {
                $rowErrors[] = $row['row_error'];
            } elseif ($id === false) {
                $rowErrors[] = 'ID harus berupa bilangan bulat positif.';
            } elseif (isset($seenIds[$id])) {
                $rowErrors[] = 'ID muncul lebih dari satu kali.';
            }
            if ($id !== false) {
                $seenIds[$id] = true;
            }

            $record = $id !== false ? $records->get($id) : null;
            if ($rowErrors === [] && $record === null) {
                $rowErrors[] = 'Data dengan ID tersebut tidak ditemukan.';
            }

            $changes = [];
            if ($rowErrors === [] && $entity === 'users') {
                if (! hash_equals((string) $record->email, (string) $row['email'])) {
                    $rowErrors[] = 'Email hanya berfungsi sebagai identitas dan tidak boleh diubah.';
                }
                $name = trim($row['name']);
                if ($name === '' || mb_strlen($name) > 255) {
                    $rowErrors[] = 'Nama wajib diisi dan maksimal 255 karakter.';
                } elseif ($record->name !== $name) {
                    $changes['name'] = $name;
                }
                $snapshot[] = [$record->id, $record->email, $record->name];
            } elseif ($rowErrors === []) {
                $changes = $this->branchChanges($row, $record, $rowErrors);
                $snapshot[] = [
                    $record->id,
                    $record->code,
                    $record->name,
                    $record->address,
                    $record->phone,
                    $record->email,
                    (bool) $record->is_active,
                ];
            }

            if ($rowErrors !== []) {
                foreach ($rowErrors as $message) {
                    if (count($errors) < 100) {
                        $errors[] = ['line' => $row['line'], 'message' => $message];
                    }
                }
                $preview[] = ['line' => $row['line'], 'status' => 'invalid', 'changed_fields' => []];
            } else {
                $validatedRows[] = [
                    'id' => $record->id,
                    'email' => $entity === 'users' ? $record->email : null,
                    'code' => $entity === 'branches' ? $record->code : null,
                    'changes' => $changes,
                ];
                if (count($preview) < self::PREVIEW_ROWS) {
                    $preview[] = [
                        'line' => $row['line'],
                        'status' => $changes === [] ? 'unchanged' : 'ready',
                        'changed_fields' => array_keys($changes),
                    ];
                }
            }
        }

        $snapshotHash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
        $previewToken = hash_hmac(
            'sha256',
            $entity.'|'.$fileHash.'|'.$snapshotHash,
            (string) config('app.key'),
        );

        return [
            'rows' => $validatedRows,
            'result' => [
                'entity' => $entity,
                'file_sha256' => $fileHash,
                'preview_token' => $previewToken,
                'total_rows' => count($rawRows),
                'valid_rows' => count($validatedRows),
                'error_count' => count($errors),
                'errors' => $errors,
                'preview' => array_slice($preview, 0, self::PREVIEW_ROWS),
            ],
        ];
    }

    private function branchChanges(array $row, Branch $record, array &$errors): array
    {
        if (! hash_equals((string) $record->code, (string) $row['code'])) {
            $errors[] = 'Kode cabang hanya berfungsi sebagai identitas dan tidak boleh diubah.';
        }

        $name = trim($row['name']);
        if ($name === '' || mb_strlen($name) > 255) {
            $errors[] = 'Nama cabang wajib diisi dan maksimal 255 karakter.';
        }

        $changes = [];
        foreach (['address', 'phone', 'email'] as $field) {
            $value = trim($row[$field]);
            $value = $value === '' ? null : $value;
            if ($value !== null && mb_strlen($value) > 255) {
                $errors[] = ucfirst($field).' maksimal 255 karakter.';
            }
            if ($field === 'email' && $value !== null && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Email cabang tidak valid.';
            }
            if ($record->{$field} !== $value) {
                $changes[$field] = $value;
            }
        }
        if ($record->name !== $name) {
            $changes['name'] = $name;
        }

        $active = match (strtolower(trim($row['is_active']))) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };
        if ($active === null) {
            $errors[] = 'is_active hanya menerima 1, 0, true, atau false.';
        } elseif ((bool) $record->is_active !== $active) {
            $changes['is_active'] = $active;
        }

        return $changes;
    }

    private function headers(string $entity): array
    {
        if (! array_key_exists($entity, self::HEADERS)) {
            throw new DatabaseSpreadsheetException('Jenis spreadsheet tidak didukung.', 404);
        }

        return self::HEADERS[$entity];
    }

    private function safeCsvCell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }

    private function restoreCsvCell(string $value): string
    {
        return preg_match("/^'[\\t\\r\\n ]*[=+\\-@]/u", $value) === 1
            ? substr($value, 1)
            : $value;
    }

    private function recordEvent(string $entity, string $event, string $status, int $userId, array $details = []): void
    {
        DatabaseMaintenanceLog::create([
            'action' => "database_spreadsheet.{$event}.{$entity}",
            'execution_time_ms' => 0,
            'status' => $status,
            'output_details' => [
                'entity' => $entity,
                ...$details,
            ],
            'triggered_by' => $userId,
            'row_status' => 1,
        ]);
    }
}
