<?php

namespace App\Http\Requests\Manage;

use App\Models\CourseUpload;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartMaterialUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'filename' => ['required', 'string', 'max:255', 'regex:/\.(pdf|mp4|m4v|mov)$/i'],
            'size' => ['required', 'integer', 'min:1', 'max:'.CourseUpload::MAX_SIZE],
            'last_modified' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'filename.regex' => 'Csak PDF- vagy videófájl (MP4, M4V, MOV) tölthető fel.',
            'size.max' => 'A fájl legfeljebb 8 GB lehet.',
        ];
    }
}
