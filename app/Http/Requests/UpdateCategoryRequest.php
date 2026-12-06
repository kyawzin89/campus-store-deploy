<?php

namespace App\Http\Requests;

use App\Rules\ValidCatalogName;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->isAdmin() ?? false; }
    public function rules(): array { return ['name' => ['required', 'string', 'max:255', 'unique:categories,name,' . $this->route('category')?->id, new ValidCatalogName]]; }
}
