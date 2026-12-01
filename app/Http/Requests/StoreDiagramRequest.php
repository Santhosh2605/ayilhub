<?php

namespace App\Http\Requests;

use App\Models\Diagram;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreDiagramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()?->canManageDiagrams() ?? false;
    }

    public function rules(): array
    {
        $maxKilobytes = (int) config('archhub.uploads.max_size_kb', 25600);

        return [
            'project_id' => ['required', Rule::exists(Project::class, 'id')],
            'title' => ['required', 'string', 'max:160'],
            'diagram_type' => ['required', Rule::in(array_keys(Diagram::TYPES))],
            'version' => ['required', 'string', 'max:24'],
            'environment' => ['required', Rule::exists('environments', 'code')->where('is_active', true)],
            'description' => ['nullable', 'string', 'max:2000'],
            'file' => [
                'required',
                'file',
                "max:{$maxKilobytes}",
                // `extensions` (not `mimes`) because .drawio and .vsdx have no reliable MIME map.
                'extensions:'.implode(',', config('archhub.uploads.allowed_extensions')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.extensions' => 'Allowed formats: '.strtoupper(implode(', ', config('archhub.uploads.allowed_extensions'))).'.',
            'file.max' => 'The diagram may not be larger than '.round(config('archhub.uploads.max_size_kb') / 1024).' MB.',
        ];
    }
}
