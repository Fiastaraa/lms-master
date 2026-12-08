<?php

namespace App\Filament\Support;

use Illuminate\Validation\ValidationException;

class FormValidation
{
    public static function pass(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $errors[str_starts_with($key, 'data.') ? $key : 'data.'.$key] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
