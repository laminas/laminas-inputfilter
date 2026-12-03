<?php

declare(strict_types=1);

namespace Laminas\InputFilter;

use Laminas\Filter\FilterChainInterface;
use Laminas\Validator\IsArray;
use Laminas\Validator\ValidatorChain;
use Laminas\Validator\ValidatorChainInterface;
use NoDiscard;

use function array_map;
use function assert;
use function is_array;
use function sprintf;

/**
 * @psalm-import-type InputSpecification from InputFilterInterface
 * @final
 */
class ArrayInput extends Input
{
    /**
     * Error message key used when the array validator chain accepts a value that is not an array
     */
    public const NOT_ARRAY_FAILURE_VALIDATION_KEY = '__arrayInputNotArrayFailure';

    /** @deprecated since 2.30.1 The default value should be null as in parent `Input` */
    protected mixed $value = [];

    /**
     * @param ValidatorChainInterface $arrayValidatorChain A validator chain that is applied to the input value as a
     *                                                     whole, before the elements of the array are validated
     *                                                     individually by the `$validatorChain`. Its purpose is to
     *                                                     verify that the value is an array, and to provide
     *                                                     customisable error messages when it is not, typically with
     *                                                     an {@link IsArray} validator.
     * @param non-empty-string|int $name
     * @param InputSpecification $options
     */
    public function __construct(
        FilterChainInterface $filterChain,
        ValidatorChainInterface $validatorChain,
        protected ValidatorChainInterface $arrayValidatorChain,
        string|int $name,
        array $options = [],
    ) {
        parent::__construct($filterChain, $validatorChain, $name, $options);
    }

    public function getArrayValidatorChain(): ValidatorChainInterface
    {
        return $this->arrayValidatorChain;
    }

    /**
     * @deprecated since 2.30.1 Once the default value is null, this method is no longer required
     *
     * @inheritDoc
     */
    public function resetValue(): static
    {
        $this->value    = [];
        $this->hasValue = false;
        return $this;
    }

    /**
     * @deprecated Since 3.0. The filtered value is included in the result of {@link validate()} and is not
     *             present when using the new validation API. This method continues to work as it did previously
     *             when using the old API.
     *
     * @inheritDoc
     */
    public function getValue(): mixed
    {
        if (! is_array($this->value)) {
            return $this->value;
        }

        $filter = $this->getFilterChain();

        return array_map(
            $filter->filter(...),
            $this->value,
        );
    }

    /**
     * @deprecated Since 3.0. Please migrate to the new validation method {@link validate()} that returns a result
     *             object instead of a boolean, and does not mutate internal state.
     *
     * @inheritDoc
     */
    public function isValid(array|null $context = null): bool
    {
        if (! $this->hasValue && $this->hasFallback) {
            $this->setValue($this->getFallbackValue());
            return true;
        }

        if (! $this->hasValue && $this->required) {
            if ($this->errorMessage === null) {
                $this->errorMessage = $this->prepareRequiredValidationFailureMessage();
            }
            return false;
        }

        if (! $this->hasValue) {
            return true;
        }

        if (! $this->continueIfEmpty && ! $this->allowEmpty) {
            $this->injectNotEmptyValidator();
        }

        $values = $this->getValue();

        if (! is_array($values)) {
            $this->errorMessage = $this->prepareNotArrayFailureMessage();

            return false;
        }

        $validator = $this->getValidatorChain();
        $result    = true;

        if ($this->required && empty($values)) {
            if ($this->errorMessage === null) {
                $this->errorMessage = $this->prepareRequiredValidationFailureMessage();
            }
            return false;
        }

        foreach ($values as $value) {
            $empty = $value === null || $value === '' || $value === [];
            if ($empty && ! $this->isRequired() && ! $this->continueIfEmpty()) {
                $result = true;
                continue;
            }
            if ($empty && $this->allowEmpty() && ! $this->continueIfEmpty()) {
                $result = true;
                continue;
            }
            $result = $validator->isValid($value, $context);
            if (! $result) {
                if ($this->hasFallback) {
                    $this->setValue($this->getFallbackValue());
                    return true;
                }
                break;
            }
        }

        return $result;
    }

    /**
     * Validate an array of values for this input
     *
     * Validation is performed in two stages:
     *
     * 1. The value as a whole is validated with the {@link getArrayValidatorChain() array validator chain}, the
     *    purpose of which is to ensure that the value is an array. Error messages for this stage are found at the top
     *    level of the result's error messages.
     * 2. Each element of the array is filtered and validated individually, exactly as {@link Input::validate()} would
     *    with this input's filter chain, validator chain and empty-value rules. Error
     *    messages for each invalid element are nested in the result's error messages using the same key as the
     *    element in the input array.
     *
     * The rules for `required`, `allow_empty` and `continue_if_empty` are applied as follows:
     *
     * - `null` (i.e. a missing value) and an empty array are considered "empty". An empty value is valid when the
     *   input has a fallback value, or when the input is not required. Required inputs fail validation when empty.
     * - Each element of the array is subject to the same empty-value rules as {@link Input::validate()}, i.e.
     *   empty elements are skipped when the input is not required, or allows empty values without
     *   `continue_if_empty`. As with `Input`, emptiness is determined from the unfiltered element.
     *
     * The fallback value is only used when the value is empty: unlike the deprecated {@link isValid()}, an invalid
     * value does not result in the fallback value being used.
     *
     * @param array<array-key, mixed> $context
     */
    #[NoDiscard]
    public function validate(mixed $value, array $context): InputValidationResult
    {
        if ($value === null || $value === []) {
            return $this->validateEmptyValue($value);
        }

        $arrayResult = $this->validateArray($value, $context);
        if (! $arrayResult->valid()) {
            return $arrayResult;
        }

        // A passing result from `validateArray()` guarantees that the value is an array
        assert(is_array($value));

        /**
         * Each element is filtered and validated by a plain `Input` sharing this input's chains and empty-value rules.
         * The fallback value is deliberately omitted as it applies to the array as a whole and not to its elements.
         */
        $elementInput = new Input($this->filterChain, $this->validatorChain, $this->name, [
            'required'          => $this->required,
            'allow_empty'       => $this->allowEmpty,
            'continue_if_empty' => $this->continueIfEmpty,
        ]);

        $filtered = [];
        $messages = [];

        /** @psalm-var mixed $element */
        foreach ($value as $key => $element) {
            $result = $elementInput->validate($element, $context);

            $filtered[$key] = $result->value();
            if (! $result->valid()) {
                $messages[$key] = $result->getMessages();
            }
        }

        return $messages === []
            ? InputValidationResult::pass($this->name, $value, $filtered)
            : InputValidationResult::fail($this->name, $value, $filtered, new ErrorMessages($messages));
    }

    private function validateEmptyValue(mixed $value): InputValidationResult
    {
        if ($this->hasFallback) {
            /**
             * Consistent with `Input::validate()`, the fallback value is filtered
             *
             * @psalm-var mixed $fallback
             */
            $fallback = is_array($this->fallbackValue)
                ? array_map($this->filterChain->filter(...), $this->fallbackValue)
                : $this->fallbackValue;

            return InputValidationResult::pass($this->name, $value, $fallback);
        }

        if (! $this->required) {
            return InputValidationResult::pass($this->name, $value, $value);
        }

        return InputValidationResult::fail(
            $this->name,
            $value,
            $value,
            new ErrorMessages([
                InputInterface::EMPTY_FAILURE_VALIDATION_KEY => sprintf(
                    'The value for "%s" is required and must be a non-empty array',
                    $this->name,
                ),
            ]),
        );
    }

    /**
     * Validate the input value as a whole using the array validator chain
     *
     * The result only passes when the value is an array. Error messages in a failed result are found at the top level.
     *
     * @param array<array-key, mixed> $context
     */
    private function validateArray(mixed $value, array $context): InputValidationResult
    {
        if (! $this->arrayValidatorChain->isValid($value, $context)) {
            return InputValidationResult::fail(
                $this->name,
                $value,
                $value,
                new ErrorMessages($this->arrayValidatorChain->getMessages()),
            );
        }

        /**
         * A non-array value cannot be considered valid, regardless of what the array validator chain says.
         * Instead of mutating the chain, fail validation with a message that advises the user to customise the chain.
         */
        if (! is_array($value)) {
            return InputValidationResult::fail(
                $this->name,
                $value,
                $value,
                new ErrorMessages([
                    self::NOT_ARRAY_FAILURE_VALIDATION_KEY => sprintf(
                        'The value for "%s" must be an array. Add an "IsArray" validator to this input’s array '
                        . 'validator chain in order to customise this validation failure message',
                        $this->name,
                    ),
                ]),
            );
        }

        return InputValidationResult::pass($this->name, $value, $value);
    }

    public function merge(InputInterface $input): static
    {
        parent::merge($input);

        if ($input instanceof self) {
            $source = $input->getArrayValidatorChain();
            $target = $this->arrayValidatorChain;
            assert($source instanceof ValidatorChain && $target instanceof ValidatorChain);
            $target->merge($source);
        }

        return $this;
    }

    /**
     * @deprecated Since 3.0. This method is part of the old API and will be removed in 4.0
     *
     * @return array<string, string>
     */
    private function prepareNotArrayFailureMessage(): array
    {
        $chain = $this->getValidatorChain();
        /**
         * @todo We cannot call half these methods on ValidatorChainInterface, so we must devise a better way
         *       of configuring the 'Not Array' error messages, and, allowing users to translate these error messages.
         */
        assert($chain instanceof ValidatorChain);
        $isArray = $chain->plugin(IsArray::class);

        foreach ($chain->getValidators() as $validator) {
            if ($validator['instance'] instanceof IsArray) {
                $isArray = $validator['instance'];
                break;
            }
        }

        $result = $isArray->isValid($this->getValue());
        assert($result === false);

        return $isArray->getMessages();
    }
}
