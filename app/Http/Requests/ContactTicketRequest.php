<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\TicketCategory;
use Illuminate\Validation\Rule;

/**
 * Nouveau ticket de contact.
 */
class ContactTicketRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::in(array_keys(TicketCategory::activeOptions()))],
            'subject'  => ['required', 'string', 'max:255'],
            'body'     => ['required', 'string', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.required' => 'Catégorie invalide.',
            'category.in'       => 'Catégorie invalide.',
            'subject.required'  => 'Le sujet est requis (255 caractères max.).',
            'subject.max'       => 'Le sujet est requis (255 caractères max.).',
            'body.required'     => 'Le message est requis.',
        ];
    }
}
