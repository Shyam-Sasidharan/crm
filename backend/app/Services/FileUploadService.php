<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileUploadService
{
    public function replaceImage(UploadedFile $file, string $directory, ?string $existingPath = null): string
    {
        $disk = (string) config('crm.uploads.disk', 'public');
        $extension = $this->safeExtension($file);
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, $disk);

        if ($existingPath && $existingPath !== $storedPath) {
            $this->delete($existingPath);
        }

        return $storedPath;
    }

    public function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        $disk = (string) config('crm.uploads.disk', 'public');
        if (Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    private function safeExtension(UploadedFile $file): string
    {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $guessed = mb_strtolower((string) $file->guessExtension());

        if (in_array($guessed, $allowed, true)) {
            return $guessed === 'jpeg' ? 'jpg' : $guessed;
        }

        return 'png';
    }
}
