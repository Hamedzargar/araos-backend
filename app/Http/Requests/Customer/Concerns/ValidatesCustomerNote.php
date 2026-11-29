<?php

namespace App\Http\Requests\Customer\Concerns;

trait ValidatesCustomerNote
{
    /**
     * @return array<string, mixed>
     */
    protected function noteRules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }
}
