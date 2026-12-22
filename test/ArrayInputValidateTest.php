<?php

declare(strict_types=1);

namespace LaminasTest\InputFilter;

use Laminas\Filter\StringTrim;
use Laminas\InputFilter\ArrayInput;
use Laminas\InputFilter\ErrorMessages;
use Laminas\InputFilter\Exception\InvalidArgumentException;
use Laminas\InputFilter\Factory;
use Laminas\InputFilter\InputFilter;
use Laminas\InputFilter\InputFilterInterface;
use Laminas\InputFilter\InputFilterValidationResult;
use Laminas\InputFilter\InputInterface;
use Laminas\Validator\Digits;
use Laminas\Validator\IsArray;
use Laminas\Validator\IsCountable;
use Laminas\Validator\NotEmpty;
use Laminas\Validator\ValidatorChain;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function sprintf;

/** @psalm-import-type InputSpecification from InputFilterInterface */
#[CoversClass(ArrayInput::class)]
final class ArrayInputValidateTest extends TestCase
{
    /** @param InputSpecification $spec */
    private function createInput(array $spec): ArrayInput
    {
        $factory = TestHelper::getContainer()->get(Factory::class);
        $input   = $factory->createInput(['type' => ArrayInput::class, 'name' => 'foo'] + $spec);
        self::assertInstanceOf(ArrayInput::class, $input);

        return $input;
    }

    /** @return iterable<string, array{0: bool, 1: bool, 2: bool, 3: bool}> */
    public static function flagMatrix(): iterable
    {
        foreach ([true, false] as $required) {
            foreach ([true, false] as $allowEmpty) {
                foreach ([true, false] as $continueIfEmpty) {
                    $key = sprintf(
                        'Req: %s, Allow: %s, Cont: %s',
                        $required ? 'T' : 'F',
                        $allowEmpty ? 'T' : 'F',
                        $continueIfEmpty ? 'T' : 'F',
                    );

                    yield $key => [$required, $allowEmpty, $continueIfEmpty, ! $required];
                }
            }
        }
    }

    #[DataProvider('flagMatrix')]
    public function testMissingOrEmptyArrayIsOnlyValidWhenNotRequired(
        bool $required,
        bool $allowEmpty,
        bool $continueIfEmpty,
        bool $expectValid,
    ): void {
        $input = $this->createInput([
            'required'          => $required,
            'allow_empty'       => $allowEmpty,
            'continue_if_empty' => $continueIfEmpty,
        ]);

        foreach ([null, []] as $value) {
            $result = $input->validate($value, ['foo' => $value]);
            self::assertSame($expectValid, $result->valid());
            self::assertSame($value, $result->rawValue());
            self::assertSame($value, $result->value());
            self::assertSame('foo', $result->name());

            if ($expectValid) {
                self::assertCount(0, $result->getMessages());
                continue;
            }

            self::assertSame([
                InputInterface::EMPTY_FAILURE_VALIDATION_KEY
                    => 'The value for "foo" is required and must be a non-empty array',
            ], $result->getMessages()->toArray());
        }
    }

    /** @return iterable<string, array{0: InputSpecification, 1: bool}> */
    public static function emptyElementProvider(): iterable
    {
        // Mirrors the expectations of `Input::validate()` for empty values
        $matrix = [
            [true, false, false, false],
            [true, true, false, true],
            [true, true, true, false],
            [true, false, true, false],
            [false, true, true, false],
            [false, false, true, false],
            [false, false, false, true],
            [false, true, false, true],
        ];

        foreach ($matrix as [$required, $allowEmpty, $continueIfEmpty, $valid]) {
            $key = sprintf(
                'Req: %s, Allow: %s, Cont: %s',
                $required ? 'T' : 'F',
                $allowEmpty ? 'T' : 'F',
                $continueIfEmpty ? 'T' : 'F',
            );

            yield $key => [
                [
                    'required'          => $required,
                    'allow_empty'       => $allowEmpty,
                    'continue_if_empty' => $continueIfEmpty,
                ],
                $valid,
            ];
        }
    }

    /** @param InputSpecification $spec */
    #[DataProvider('emptyElementProvider')]
    public function testEmptyElementsFollowTheSameRulesAsInput(array $spec, bool $valid): void
    {
        $input = $this->createInput($spec);

        foreach (['Empty String' => '', 'Null' => null, 'Empty Array' => []] as $label => $element) {
            $value  = ['Kermit', $element];
            $result = $input->validate($value, ['foo' => $value]);

            self::assertSame($valid, $result->valid(), $label);
            self::assertSame($value, $result->rawValue(), $label);
            self::assertSame($value, $result->value(), $label);

            if ($valid) {
                self::assertCount(0, $result->getMessages(), $label);
                continue;
            }

            $messages = $result->getMessages()->toArray();
            self::assertSame([1], array_keys($messages), $label);
            self::assertIsArray($messages[1]);
            self::assertSame([InputInterface::EMPTY_FAILURE_VALIDATION_KEY], array_keys($messages[1]), $label);
        }
    }

    public function testElementsThatAreEmptyAfterFilteringAreTreatedAsEmpty(): void
    {
        $spec = [
            'filters' => [
                ['name' => StringTrim::class],
            ],
        ];

        $result = $this->createInput(['required' => true] + $spec)->validate(['Kermit', '   '], []);
        self::assertFalse($result->valid());
        self::assertSame(['Kermit', ''], $result->value());
        $messages = $result->getMessages()->toArray();
        self::assertSame([1], array_keys($messages));
        self::assertIsArray($messages[1]);
        self::assertSame([InputInterface::EMPTY_FAILURE_VALIDATION_KEY], array_keys($messages[1]));

        $result = $this->createInput(['required' => false] + $spec)->validate(['Kermit', '   '], []);
        self::assertTrue($result->valid());
        self::assertSame(['Kermit', ''], $result->value());
    }

    public function testEmptyElementFailureMessageIsReplacedByNotEmptyValidator(): void
    {
        $input = $this->createInput([
            'required'   => true,
            'validators' => [
                ['name' => NotEmpty::class],
            ],
        ]);

        $result = $input->validate(['Kermit', ''], []);
        self::assertFalse($result->valid());
        $messages = $result->getMessages()->toArray();
        self::assertSame([1], array_keys($messages));
        self::assertIsArray($messages[1]);
        self::assertSame([NotEmpty::IS_EMPTY], array_keys($messages[1]));
    }

    /** @return array<string, array{0: mixed}> */
    public static function nonArrayValues(): array
    {
        return [
            'String'       => ['foo'],
            'Empty String' => [''],
            'Object'       => [(object) ['foo' => 'bar']],
            'Float'        => [1.23],
            'Integer'      => [123],
            'Boolean'      => [true],
        ];
    }

    #[DataProvider('nonArrayValues')]
    public function testNonArrayValuesAreInvalidRegardlessOfConfiguration(mixed $value): void
    {
        $input = $this->createInput([
            'required'       => false,
            'allow_empty'    => true,
            'fallback_value' => ['Fallback'],
        ]);

        $result = $input->validate($value, ['foo' => $value]);
        self::assertFalse($result->valid());
        self::assertSame($value, $result->rawValue());
        self::assertSame($value, $result->value());
        $messages = $result->getMessages()->toArray();
        self::assertSame([IsArray::NOT_ARRAY], array_keys($messages));
        self::assertIsString($messages[IsArray::NOT_ARRAY]);
        self::assertStringStartsWith('Expected an array value but ', $messages[IsArray::NOT_ARRAY]);
    }

    public function testNotArrayMessagesCanBeCustomisedWithTheArrayValidatorChain(): void
    {
        $input = $this->createInput([
            'array_validators' => [
                [
                    'name'    => IsArray::class,
                    'options' => [
                        'messages' => [IsArray::NOT_ARRAY => 'Pick some muppets'],
                    ],
                ],
            ],
        ]);

        $result = $input->validate('Kermit', []);
        self::assertFalse($result->valid());
        self::assertSame([IsArray::NOT_ARRAY => 'Pick some muppets'], $result->getMessages()->toArray());
    }

    #[DataProvider('nonArrayValues')]
    public function testNonArrayValuesAreInvalidWhenTheArrayValidatorChainDoesNotRejectThem(mixed $value): void
    {
        $input = $this->createInput([
            'array_validators' => [],
        ]);

        $result = $input->validate($value, []);
        self::assertFalse($result->valid());
        self::assertSame($value, $result->value());
        self::assertSame([
            ArrayInput::NOT_ARRAY_FAILURE_VALIDATION_KEY => 'The value for "foo" must be an array. Add an "IsArray" '
                . 'validator to this input’s array validator chain in order to customise this validation failure '
                . 'message',
        ], $result->getMessages()->toArray());
    }

    public function testTheArrayValidatorChainValidatesTheArrayAsAWholeBeforeElementsAreValidated(): void
    {
        $input = $this->createInput([
            'array_validators' => [
                ['name' => IsArray::class],
                ['name' => IsCountable::class, 'options' => ['max' => 2]],
            ],
            'validators'       => [
                ['name' => Digits::class],
            ],
        ]);

        $result = $input->validate(['x', 'y'], []);
        self::assertFalse($result->valid());
        self::assertSame([0, 1], array_keys($result->getMessages()->toArray()));

        $result = $input->validate(['x', 'y', 'z'], []);
        self::assertFalse($result->valid());
        self::assertSame(['x', 'y', 'z'], $result->value());
        self::assertSame([IsCountable::GREATER_THAN], array_keys($result->getMessages()->toArray()));
    }

    public function testTheArrayValidatorChainReceivesTheValidationContext(): void
    {
        $value   = ['Kermit'];
        $context = ['foo' => $value, 'bar' => 'baz'];
        $chain   = TestHelper::createValidatorChain();
        $chain->attach(TestHelper::createValidatorMock(true, $value, $context));

        $input = new ArrayInput(
            TestHelper::createFilterChain(),
            TestHelper::createValidatorChain(),
            $chain,
            'foo',
        );

        self::assertSame($chain, $input->getArrayValidatorChain());
        $result = $input->validate($value, $context);
        self::assertTrue($result->valid());
    }

    public function testFactoryAcceptsAValidatorChainInstanceForArrayValidators(): void
    {
        $chain = TestHelper::createValidatorChain();
        $input = $this->createInput(['array_validators' => $chain]);
        self::assertSame($chain, $input->getArrayValidatorChain());
    }

    public function testFactoryProvidesAnIsArrayValidatorByDefault(): void
    {
        $chain = $this->createInput([])->getArrayValidatorChain();
        self::assertInstanceOf(ValidatorChain::class, $chain);
        $validators = $chain->getValidators();
        self::assertCount(1, $validators);
        self::assertInstanceOf(IsArray::class, $validators[0]['instance']);
    }

    public function testFactoryRejectsInvalidArrayValidatorsSpecification(): void
    {
        $factory = TestHelper::getContainer()->get(Factory::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The `array_validators` key must be an array or a ValidatorChainInterface');

        /** @psalm-suppress InvalidArgument */
        $factory->createInput([
            'type'             => ArrayInput::class,
            'name'             => 'foo',
            'array_validators' => 'Nope',
        ]);
    }

    public function testMergingArrayInputsMergesTheArrayValidatorChain(): void
    {
        $source = $this->createInput([
            'array_validators' => [
                ['name' => IsCountable::class, 'options' => ['max' => 2]],
            ],
        ]);
        $target = $this->createInput([]);
        $target->merge($source);

        $chain = $target->getArrayValidatorChain();
        self::assertInstanceOf(ValidatorChain::class, $chain);
        $validators = $chain->getValidators();
        self::assertCount(2, $validators);
        self::assertInstanceOf(IsArray::class, $validators[0]['instance']);
        self::assertInstanceOf(IsCountable::class, $validators[1]['instance']);
    }

    public function testFiltersAreAppliedToEachElementAndKeysArePreserved(): void
    {
        $input = $this->createInput([
            'filters' => [
                ['name' => StringTrim::class],
            ],
        ]);

        $value  = ['a' => ' Miss ', 'b' => ' Piggy '];
        $result = $input->validate($value, ['foo' => $value]);
        self::assertTrue($result->valid());
        self::assertSame($value, $result->rawValue());
        self::assertSame(['a' => 'Miss', 'b' => 'Piggy'], $result->value());
    }

    public function testValidatorsReceiveEachFilteredElement(): void
    {
        $input = $this->createInput([
            'filters'    => [
                ['name' => StringTrim::class],
            ],
            'validators' => [
                ['name' => Digits::class],
            ],
        ]);

        $result = $input->validate([' 1 ', ' 2 '], []);
        self::assertTrue($result->valid());
        self::assertSame(['1', '2'], $result->value());

        $result = $input->validate([' 1 ', ' x '], []);
        self::assertFalse($result->valid());
        self::assertSame([' 1 ', ' x '], $result->rawValue());
        self::assertSame(['1', 'x'], $result->value());
        $messages = $result->getMessages()->toArray();
        self::assertSame([1], array_keys($messages));
        self::assertIsArray($messages[1]);
        self::assertSame([Digits::NOT_DIGITS], array_keys($messages[1]));
    }

    public function testAllElementsAreValidatedAndErrorsAreIndexedByTheInputKeys(): void
    {
        $input = $this->createInput([
            'validators' => [
                ['name' => Digits::class],
            ],
        ]);

        $value  = ['a' => 'x', 'b' => '1', 'c' => 'y', 7 => 'z'];
        $result = $input->validate($value, []);
        self::assertFalse($result->valid());
        self::assertSame($value, $result->value());

        $messages = $result->getMessages();
        self::assertCount(3, $messages);
        self::assertSame(['a', 'c', 7], array_keys($messages->toArray()));
        foreach (['a', 'c', 7] as $key) {
            $elementMessages = $messages[$key];
            self::assertInstanceOf(ErrorMessages::class, $elementMessages);
            self::assertSame([Digits::NOT_DIGITS], array_keys($elementMessages->toArray()));
        }
    }

    public function testFallbackIsUsedAndFilteredForMissingOrEmptyValues(): void
    {
        $input = $this->createInput([
            'required'       => true,
            'fallback_value' => [' Gonzo '],
            'filters'        => [
                ['name' => StringTrim::class],
            ],
            'validators'     => [
                ['name' => Digits::class],
            ],
        ]);

        foreach ([null, []] as $value) {
            $result = $input->validate($value, ['foo' => $value]);
            self::assertTrue($result->valid());
            self::assertSame($value, $result->rawValue());
            self::assertSame(['Gonzo'], $result->value());
            self::assertCount(0, $result->getMessages());
        }
    }

    public function testNonArrayFallbackIsUsedVerbatimForMissingOrEmptyValues(): void
    {
        $input = $this->createInput([
            'required'       => true,
            'fallback_value' => ' Gonzo ',
            'filters'        => [
                ['name' => StringTrim::class],
            ],
            'validators'     => [
                ['name' => Digits::class],
            ],
        ]);

        foreach ([null, []] as $value) {
            $result = $input->validate($value, ['foo' => $value]);
            self::assertTrue($result->valid());
            self::assertSame($value, $result->rawValue());
            // The filter chain applies to array elements, so a non-array fallback is neither filtered nor validated
            self::assertSame(' Gonzo ', $result->value());
            self::assertCount(0, $result->getMessages());
        }
    }

    public function testFallbackIsNotUsedForInvalidArrays(): void
    {
        $input = $this->createInput([
            'fallback_value' => ['1'],
            'validators'     => [
                ['name' => Digits::class],
            ],
        ]);

        $result = $input->validate(['x'], []);
        self::assertFalse($result->valid());
        self::assertSame(['x'], $result->value());
    }

    public function testValidateDoesNotMutateInternalState(): void
    {
        $input = $this->createInput([
            'validators' => [
                ['name' => Digits::class],
            ],
        ]);

        $result = $input->validate(['x'], []);
        self::assertFalse($result->valid());
        $result = $input->validate(['1'], []);
        self::assertTrue($result->valid());
        $result = $input->validate(['Kermit', ''], []);
        self::assertFalse($result->valid());
        $result = $input->validate('Kermit', []);
        self::assertFalse($result->valid());

        /** @psalm-suppress DeprecatedMethod */
        self::assertFalse($input->hasValue());
        /** @psalm-suppress DeprecatedMethod */
        self::assertNull($input->getRawValue());
        // The NotEmpty validator is not injected into the chain
        $chain = $input->getValidatorChain();
        self::assertInstanceOf(ValidatorChain::class, $chain);
        self::assertCount(1, $chain->getValidators());
        $arrayChain = $input->getArrayValidatorChain();
        self::assertInstanceOf(ValidatorChain::class, $arrayChain);
        self::assertCount(1, $arrayChain->getValidators());
    }

    public function testArrayInputWithinAnInputFilter(): void
    {
        $inputFilter = new InputFilter(TestHelper::createInputFilterFactory());
        $inputFilter->add([
            'type'       => ArrayInput::class,
            'filters'    => [
                ['name' => StringTrim::class],
            ],
            'validators' => [
                ['name' => Digits::class],
            ],
        ], 'numbers');

        $result = $inputFilter->validate(['numbers' => [' 1 ', '2']]);
        self::assertTrue($result->valid());
        self::assertSame(['numbers' => ['1', '2']], $result->value());

        $result = $inputFilter->validate(['numbers' => ['1', 'x']]);
        self::assertFalse($result->valid());
        $messages = $this->messagesFor($result, 'numbers');
        self::assertSame([1], array_keys($messages));
        self::assertIsArray($messages[1]);
        self::assertArrayHasKey(Digits::NOT_DIGITS, $messages[1]);

        $result = $inputFilter->validate(['numbers' => '1']);
        self::assertFalse($result->valid());
        self::assertArrayHasKey(IsArray::NOT_ARRAY, $this->messagesFor($result, 'numbers'));

        $result = $inputFilter->validate([]);
        self::assertFalse($result->valid());
        self::assertArrayHasKey(InputInterface::EMPTY_FAILURE_VALIDATION_KEY, $this->messagesFor($result, 'numbers'));
    }

    private function messagesFor(InputFilterValidationResult $result, string $name): array
    {
        $messages = $result->getMessages()->toArray()[$name] ?? null;
        self::assertIsArray($messages);

        return $messages;
    }
}
