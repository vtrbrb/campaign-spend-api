<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;
use LogicException;

class StoreImportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // 100 MB matches Sail's PHP upload limit. Bigger exports go through
            // `artisan spend:import`, which reads them from disk.
            'file' => ['required', File::types(['csv', 'txt'])->max(100 * 1024)],
        ];
    }

    public function export(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile
            ? $file
            : throw new LogicException('The upload was validated as a single file.');
    }
}
