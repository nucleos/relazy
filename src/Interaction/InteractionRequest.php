<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Interaction;

use Exception;
use InvalidArgumentException;
use Nucleos\Relazy\Exception\RelazyException;
use Symfony\Component\Console\Input\InputOption;

/**
 * Define a user information request.
 *
 * @phpstan-type Options array{
 *     description: string,
 *     choices: array<string>,
 *     choices_shortcuts: array<string, string>,
 *     command_argument: bool,
 *     command_shortcut: string|array<string>|null,
 *     interactive: bool,
 *     default: bool|float|int|string|null,
 *     interactive_help: string,
 *     interactive_help_shortcut: string,
 *     hidden_answer: bool,
 *     optional: bool
 * }
 */
final class InteractionRequest
{
    /**
     * @var Options
     */
    private static array $defaults   = [
        'description'               => '',
        'choices'                   => [],
        'choices_shortcuts'         => [],
        'command_argument'          => true,
        'command_shortcut'          => null,
        'interactive'               => true,
        'default'                   => null,
        'interactive_help'          => '',
        'interactive_help_shortcut' => 'h',
        'hidden_answer'             => false,
        'optional'                  => false,
    ];

    private readonly string $name;

    /**
     * @var Options
     */
    private array $options;

    private mixed $value;

    private bool $hasValue = false;

    private readonly InteractionType $type;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(string $name, InteractionType $type, array $options = [])
    {
        $this->name = $name;
        $this->type = $type;

        $invalidOptions = array_diff(array_keys($options), array_keys(self::$defaults));
        if ([] !== $invalidOptions) {
            throw new RelazyException('Invalid config option(s) ['.implode(', ', $invalidOptions).']');
        }

        if (InteractionType::CONFIRMATION === $type) {
            $options['default'] = false;
        }

        /** @var Options $merged */
        $merged        = array_merge(self::$defaults, $options);
        $this->options = $merged;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): InteractionType
    {
        return $this->type;
    }

    /**
     * @template K of key-of<Options>
     *
     * @param K $name
     *
     * @return Options[K]
     */
    public function getOption(string $name): mixed
    {
        return $this->options[$name];
    }

    public function getDescription(): string
    {
        return $this->options['description'];
    }

    /**
     * @return array<string>
     */
    public function getChoices(): array
    {
        return $this->options['choices'];
    }

    /**
     * @return array<string, string>
     */
    public function getChoiceShortcuts(): array
    {
        return $this->options['choices_shortcuts'];
    }

    public function getDefault(): bool|float|int|string|null
    {
        return $this->options['default'];
    }

    public function isHiddenAnswer(): bool
    {
        return true === $this->options['hidden_answer'];
    }

    public function isAvailableAsCommandOption(): bool
    {
        return true === $this->options['command_argument'];
    }

    public function isAvailableForInteractive(): bool
    {
        return true === $this->options['interactive'];
    }

    public function convertToCommandOption(): InputOption
    {
        $mode = InteractionType::YES_NO === $this->type || InteractionType::CONFIRMATION === $this->type
            ? InputOption::VALUE_NONE
            : InputOption::VALUE_REQUIRED;

        return new InputOption(
            $this->name,
            $this->options['command_shortcut'],
            $mode,
            $this->options['description'],
            (!$this->isAvailableForInteractive() && InteractionType::CONFIRMATION !== $this->type) ? $this->options['default'] : null
        );
    }

    public function createQuestion(): InteractiveQuestion
    {
        return new InteractiveQuestion($this);
    }

    public function setValue(mixed $value): void
    {
        try {
            $value = $this->validate($value);
        } catch (Exception $e) {
            throw new InvalidArgumentException('Validation error for ['.$this->getName().']: '.$e->getMessage(), $e->getCode(), $e);
        }

        $this->value    = $value;
        $this->hasValue = true;
    }

    public function validate(mixed $value): mixed
    {
        return match ($this->type) {
            InteractionType::CHOICE       => $this->validateChoice($value),
            InteractionType::TEXT         => $this->validateText($value),
            InteractionType::YES_NO       => $this->validateYesNo($value),
            InteractionType::CONFIRMATION => $this->validateConfirmation($value),
        };
    }

    public function getValue(): mixed
    {
        if ($this->isMissing()) {
            throw new RelazyException(\sprintf('No value [%s] available', $this->name));
        }

        return $this->hasValue() ? $this->value : $this->options['default'];
    }

    public function hasValue(): bool
    {
        return $this->hasValue;
    }

    /**
     * Whether a value is required but neither given nor available as default.
     */
    public function isMissing(): bool
    {
        return !$this->hasValue && null === $this->options['default'] && true !== $this->options['optional'];
    }

    private function validateChoice(mixed $value): mixed
    {
        if (!\in_array($value, $this->options['choices'], true)) {
            throw new InvalidArgumentException('Must be one of '.json_encode($this->options['choices'], JSON_THROW_ON_ERROR));
        }

        return $value;
    }

    private function validateText(mixed $value): mixed
    {
        $isOmittedOptional = null === $value && true === $this->options['optional'];

        if (!$isOmittedOptional && (!\is_string($value) || '' === $value)) {
            throw new InvalidArgumentException('Text must be provided');
        }

        return $value;
    }

    private function validateYesNo(mixed $value): string
    {
        $answer = \is_bool($value) ? ($value ? 'y' : 'n') : strtolower(substr(\is_scalar($value) ? (string) $value : '', 0, 1));

        if ('y' !== $answer && 'n' !== $answer) {
            throw new InvalidArgumentException("Must be 'y' or 'n'");
        }

        return $answer;
    }

    private function validateConfirmation(mixed $value): bool
    {
        if (\is_bool($value)) {
            return $value;
        }

        return match (strtolower(trim(\is_scalar($value) ? (string) $value : ''))) {
            'y', 'yes', 'true', '1'     => true,
            'n', 'no', 'false', '0', '' => false,
            default                     => throw new InvalidArgumentException("Must be 'y' or 'n'"),
        };
    }
}
