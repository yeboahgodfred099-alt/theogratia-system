<?php

namespace App\Services\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateAssetService
{
    public function storeUploadedFile(UploadedFile $file, string $directory): array
    {
        $disk = 'local';
        $safeExt = $file->getClientOriginalExtension();
        $storedName = Str::uuid()->toString().($safeExt !== '' ? ".{$safeExt}" : '');
        $path = $file->storeAs($directory, $storedName, $disk);

        return [
            'disk' => $disk,
            'storage_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize() ?: 0,
        ];
    }

    public function download(string $disk, string $storagePath, string $downloadName): StreamedResponse
    {
        abort_unless(Storage::disk($disk)->exists($storagePath), 404, 'Attachment not found.');

        return Storage::disk($disk)->download($storagePath, $downloadName);
    }

    public function delete(string $disk, string $storagePath): void
    {
        if (Storage::disk($disk)->exists($storagePath)) {
            Storage::disk($disk)->delete($storagePath);
        }
    }
}
