<?php

namespace Rivet\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Validates one item, or a list of items for the mass actions.
 */
abstract class ValidatorService
{
    protected bool $is_mass;

    protected $rules = [];

    protected bool $is_validated = true;

    protected ?array $errors = null;

    public function __construct(array $fields)
    {
        $this->is_mass = ! empty($fields) && ! is_assoc_array($fields);

        foreach ($this->is_mass ? $fields : [$fields] as $key => $item) {
            $validator = Validator::make($item, $this->rules);

            if ($validator->fails()) {
                $this->is_validated = false;
                $this->errors = array_merge(
                    $this->errors ?? [], $this->formatErrors($validator->errors()->toArray(), $key)
                );
            }
        }
    }

    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * The rules of a field, minus the ignored ones.
     */
    public function getRule(string $name, array $unset = []): array
    {
        $rules = $this->rules[$name];

        return array_values(array_diff(
            is_string($rules) ? explode('|', $rules) : $rules, $unset
        ));
    }

    public function isValidated(): bool
    {
        return $this->is_validated;
    }

    /**
     * Error messages by field: nested like the payload for a single item,
     * prefixed by its position ('0:name') in a list.
     */
    public function getErrors(): ?array
    {
        return $this->errors;
    }

    private function formatErrors(array $errors, int $position): array
    {
        if ($this->is_mass) {
            return Arr::prependKeysWith($errors, "{$position}:");
        }

        foreach ($errors as $field => $messages) {
            // Name the field alone in the message, not its full path.
            $errors[$field] = str_replace($field, Str::afterLast($field, '.'), $messages);
        }

        return Arr::undot($errors);
    }
}
