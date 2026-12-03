# Migration from Version 2 to 3

`laminas-inputfilter` version 3 has a significant number of changes that may affect your application.
This document details those changes, and provides suggestions on how to update your application to work with version 3.

## New Features

### Support for Service Manager v4, Filter v3 and Validator v3

Version 4 of Service Manager brought breaking changes to "Plugin Managers" affecting a number of Laminas components.
These changes necessitated new major versions of libraries that implemented Plugin Managers including 2 critical dependencies here, namely [`laminas-filter`](https://docs.laminas.dev/laminas-filter/) and [`laminas-validator`](https://docs.laminas.dev/laminas-validator/).

This was a good opportunity to address a number of quality improvements across these components meaning more backwards incompatible changes.

These have been addressed in the v3 release allowing upgrade of all these linked dependencies in your applications.

## General Changes

### Native Parameter and Return Types

Native types have been added throughout the codebase;
this means that if you have custom code that extends classes shipped in `laminas-inputfilter` or implements shipped interfaces, it is very likely that you will receive errors for incompatible method signatures.

You will need to address these on a case by case basis by inspecting the inherited class/interface and adjusting overridden method signatures to match.

### Final by Default

A number of classes now have the [`final` keyword](https://www.php.net/manual/language.oop5.final.php).

As a general rule, we are endeavouring to finalise all classes that have not been explicitly designed for inheritance.
This helps reduce our maintenance burden by using encapsulation to allow internal changes or improvements without breaking BC.
It also encourages better design in end-user projects.

### Removal of "Getters" and "Setters"

Most shipped classes have fewer methods.
Whilst we will list removed methods in this guide, not all of those removals will be exhaustively documented.
Generally speaking 'setters' and 'getters' have been removed in favour of constructor injection.

So, where previously a class may have had a method such as `setPluginManager()`, that dependency will now be required in the constructor and the method will be removed along with its companion `getPluginManager()`

## Signature and Behaviour Changes

List detailed changes to classes here.

### `ArrayInput`

#### Constructor Signature

`ArrayInput` requires an additional validator chain, the "array validator chain", as its third constructor argument, before the input name:

```php
use Laminas\InputFilter\ArrayInput;

$input = new ArrayInput(
    $filterChain,
    $validatorChain,
    $arrayValidatorChain,
    'my-input-name',
    $options,
);
```

The array validator chain validates the input value as a whole, whereas the filter chain and the validator chain apply to each element of the array individually.
Its purpose is to ensure that the value is an array, and to allow you to customise or translate the error message produced when it is not.

When inputs are created by the input filter factory, the array validator chain is configured with the new `array_validators` specification key.
This key accepts the same values as the `validators` key.
When it is omitted, the chain contains a single `IsArray` validator:

```php
use Laminas\InputFilter\ArrayInput;
use Laminas\Validator\Digits;
use Laminas\Validator\IsArray;
use Laminas\Validator\IsCountable;

$inputFilter->add([
    'type'             => ArrayInput::class,
    'name'             => 'ids',
    'array_validators' => [
        [
            'name'    => IsArray::class,
            'options' => [
                'messages' => [
                    IsArray::NOT_ARRAY => 'Please select one or more items',
                ],
            ],
        ],
        ['name' => IsCountable::class, 'options' => ['max' => 5]],
    ],
    'validators'       => [
        ['name' => Digits::class],
    ],
]);
```

As shown above, the array validator chain can also be used for rules that apply to the array as a whole, such as the number of elements.

If the array validator chain accepts a value that is not an array, for example, because it is empty, validation still fails, with an error message under the key `ArrayInput::NOT_ARRAY_FAILURE_VALIDATION_KEY`.
Add an `IsArray` validator to the chain to customise this message.

The array validator chain is only used by the new stateless `validate()` method.
The deprecated `isValid()` method continues to behave as it did in version 2.

#### Default Value

The default, uninitialised value of an `ArrayInput` is now `null`, consistent with `Input`, instead of an empty array.
This means that calls to `getValue()` and `getRawValue()` return `null` after construction, or after a call to `resetValue()` which is a BC break for this type of input.

#### Validation With `validate()`

`ArrayInput::validate()` validates a value in the following order:

1. A missing value (`null`) or an empty array is considered empty.
   An empty value is valid when the input has a fallback value, or when the input is not required.
   A required input without a fallback value fails validation, regardless of the `allow_empty` and `continue_if_empty` options.
2. Any other value is validated with the array validator chain.
   Values that are not arrays, including empty strings, are invalid, and the fallback value is not used.
3. Each element of the array is filtered, then validated, using the same rules as `Input::validate()`.
   The `required`, `allow_empty` and `continue_if_empty` options apply to each element, and an element is considered empty when its **filtered** value is empty.
   For example, given a `StringTrim` filter, an element containing only whitespace is empty.

The following behaviour differs from the deprecated `isValid()` method:

- Every element is validated, whereas `isValid()` stopped at the first invalid element.
- The fallback value is only used when the value is empty.
  An invalid array no longer results in the fallback value being used.
- An array fallback value is filtered element by element.
  A fallback value that is not an array is used as-is, without filtering.
- Empty elements of an input with `continue_if_empty` enabled must be rejected by a validator in the chain, such as `NotEmpty`.
  If the validator chain accepts an empty element, validation fails, consistent with `Input::validate()`.
- When the array validator chain fails, the value returned by the validation result is not filtered.

#### Error Message Structure

Error messages for the array as a whole, i.e. when the value is empty but required, or when the array validator chain fails, are found at the top level of the result's error messages.
Error messages for individual elements are nested under the same key as the invalid element in the input array:

```php
$result = $input->validate(['a' => '1', 'b' => 'x', 'c' => 'y'], []);

$result->getMessages()->toArray();
// [
//     'b' => ['notDigits' => 'The input must contain only digits'],
//     'c' => ['notDigits' => 'The input must contain only digits'],
// ]

$result = $input->validate('1', []);

$result->getMessages()->toArray();
// [
//     'NotArray' => 'Expected an array value but string provided',
// ]
```

Previously, the messages of the first invalid element were returned without nesting, so it was not possible to determine which element was invalid.

## Removed Features

List removals here.
