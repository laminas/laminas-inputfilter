<?php

declare(strict_types=1);

namespace LaminasTest\InputFilter\Spec;

use Laminas\Filter\StringTrim;
use Laminas\InputFilter\ArrayInput;
use Laminas\InputFilter\InputFilter;
use Laminas\InputFilter\InputFilterInterface;
use Laminas\Validator\Digits;
use Laminas\Validator\Ip;
use Laminas\Validator\IsArray;
use Laminas\Validator\IsCountable;

/** @psalm-import-type InputFilterSpecification from InputFilterInterface */
final readonly class ArrayInputs implements InputFilterTestSpecInterface
{
    public function __construct()
    {
    }

    /** @inheritDoc */
    public function spec(): array
    {
        /** @psalm-var InputFilterSpecification */
        return [
            'type'   => InputFilter::class,
            'ids'    => [
                'type'       => ArrayInput::class,
                'name'       => 'ids',
                'required'   => true,
                'filters'    => [
                    ['name' => StringTrim::class],
                ],
                'validators' => [
                    ['name' => Digits::class],
                ],
            ],
            'tags'   => [
                'type'             => ArrayInput::class,
                'name'             => 'tags',
                'required'         => false,
                'array_validators' => [
                    ['name' => IsArray::class],
                    ['name' => IsCountable::class, 'options' => ['max' => 2]],
                ],
                'filters'          => [
                    ['name' => StringTrim::class],
                ],
            ],
            'nested' => [
                'type' => InputFilter::class,
                'ips'  => [
                    'type'       => ArrayInput::class,
                    'name'       => 'ips',
                    'required'   => true,
                    'validators' => [
                        ['name' => Ip::class],
                    ],
                ],
            ],
        ];
    }

    /** @inheritDoc */
    public function expectations(): array
    {
        return [
            'Valid Payload'     => new Expectation(
                [
                    'ids'    => [' 1 ', '2'],
                    'tags'   => [' a ', 'b '],
                    'nested' => [
                        'ips' => ['1.1.1.1', '2.2.2.2'],
                    ],
                ],
                true,
                [],
                [
                    'ids',
                    'tags',
                    'nested.ips',
                ],
                [
                    'ids'    => ['1', '2'],
                    'tags'   => ['a', 'b'],
                    'nested' => [
                        'ips' => ['1.1.1.1', '2.2.2.2'],
                    ],
                ],
                [
                    'ids'    => [' 1 ', '2'],
                    'tags'   => [' a ', 'b '],
                    'nested' => [
                        'ips' => ['1.1.1.1', '2.2.2.2'],
                    ],
                ],
            ),
            'Empty Payload'     => new Expectation(
                [],
                false,
                [
                    'ids',
                    'nested.ips',
                ],
                [
                    'tags',
                ],
                [
                    'ids'    => null,
                    'tags'   => null,
                    'nested' => [
                        'ips' => null,
                    ],
                ],
                [
                    'ids'    => null,
                    'tags'   => null,
                    'nested' => [
                        'ips' => null,
                    ],
                ],
            ),
            'Empty Arrays'      => new Expectation(
                [
                    'ids'    => [],
                    'tags'   => [],
                    'nested' => [
                        'ips' => [],
                    ],
                ],
                false,
                [
                    'ids',
                    'nested.ips',
                ],
                [
                    'tags',
                ],
                [
                    'ids'    => [],
                    'tags'   => [],
                    'nested' => [
                        'ips' => [],
                    ],
                ],
                [
                    'ids'    => [],
                    'tags'   => [],
                    'nested' => [
                        'ips' => [],
                    ],
                ],
            ),
            'Non-Array Values'  => new Expectation(
                [
                    'ids'    => ' 1 ',
                    'tags'   => 'a',
                    'nested' => [
                        'ips' => '1.1.1.1',
                    ],
                ],
                false,
                [
                    'ids',
                    'tags',
                    'nested.ips',
                ],
                [],
                [
                    'ids'    => ' 1 ',
                    'tags'   => 'a',
                    'nested' => [
                        'ips' => '1.1.1.1',
                    ],
                ],
                [
                    'ids'    => ' 1 ',
                    'tags'   => 'a',
                    'nested' => [
                        'ips' => '1.1.1.1',
                    ],
                ],
            ),
            'Invalid Elements'  => new Expectation(
                [
                    'ids'    => [' 1 ', ' x '],
                    'tags'   => ['a'],
                    'nested' => [
                        'ips' => ['1.1.1.1', 'fred'],
                    ],
                ],
                false,
                [
                    'ids',
                    'nested.ips',
                ],
                [
                    'tags',
                ],
                [
                    'ids'    => ['1', 'x'],
                    'tags'   => ['a'],
                    'nested' => [
                        'ips' => ['1.1.1.1', 'fred'],
                    ],
                ],
                [
                    'ids'    => [' 1 ', ' x '],
                    'tags'   => ['a'],
                    'nested' => [
                        'ips' => ['1.1.1.1', 'fred'],
                    ],
                ],
            ),
            'Too Many Elements' => new Expectation(
                [
                    'ids'    => ['1'],
                    'tags'   => [' a ', ' b ', ' c '],
                    'nested' => [
                        'ips' => ['1.1.1.1'],
                    ],
                ],
                false,
                [
                    'tags',
                ],
                [
                    'ids',
                    'nested.ips',
                ],
                [
                    'ids' => ['1'],
                    // The array validator chain fails before elements are filtered
                    'tags'   => [' a ', ' b ', ' c '],
                    'nested' => [
                        'ips' => ['1.1.1.1'],
                    ],
                ],
                [
                    'ids'    => ['1'],
                    'tags'   => [' a ', ' b ', ' c '],
                    'nested' => [
                        'ips' => ['1.1.1.1'],
                    ],
                ],
            ),
        ];
    }
}
