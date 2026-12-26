<?php

namespace App\Modules\Cms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MenuItemStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:120'],
            'url' => ['nullable', 'string', 'max:255', 'required_without:page_id'],
            'page_id' => ['nullable', Rule::exists('pages', 'id'), 'required_without:url'],
            'parent_id' => ['nullable', Rule::exists('menu_items', 'id')],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
