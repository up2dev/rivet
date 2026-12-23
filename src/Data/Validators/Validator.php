<?php

namespace Rivet\Data\Validators;

use Illuminate\Support\Facades\Request;
use Rivet\Services\ValidatorService;

/**
 * Base of the entity validators. In the rules, ':ID:' stands for the edited
 * item's id and ':AUTH_ID:' for the current user's id.
 */
class Validator extends ValidatorService
{
    /**
     * Rules replacing $rules on PUT and PATCH, when declared.
     */
    protected $edit_rules = [];

    public function __construct(array $fields, ?int $uid = null)
    {
        if (! empty($this->edit_rules) && in_array(Request::method(), ['PUT', 'PATCH'])) {
            $this->rules = $this->edit_rules;
        }

        $this->replacePlaceholder(':ID:', $uid);
        $this->replacePlaceholder(':AUTH_ID:', auth()->id());

        parent::__construct($fields);
    }

    private function replacePlaceholder(string $placeholder, ?int $id): void
    {
        $search = $id ? $placeholder : ["\"{$placeholder}\"", $placeholder];
        $replace = fn (mixed $rule) => is_string($rule)
            ? str_replace($search, (string) ($id ?: 'NULL'), $rule)
            : $rule;

        foreach ($this->rules as $field => $rule) {
            $this->rules[$field] = is_array($rule) ? array_map($replace, $rule) : $replace($rule);
        }
    }
}
