<?php

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Interaction;

use Nucleos\Relazy\Exception\RelazyException;

/**
 * Represents the question asked the user (formatter for InformationRequest).
 */
final class InteractiveQuestion
{
    private readonly InteractionRequest $informationRequest;

    public function __construct(InteractionRequest $informationRequest)
    {
        $this->informationRequest = $informationRequest;
    }

    public function getFormattedText(): string
    {
        if (InteractionType::CONFIRMATION === $this->informationRequest->getType()) {
            $text = 'Please confirm that ';
        } else {
            $text = 'Please provide ';
        }

        $text .= strtolower($this->informationRequest->getDescription());

        if (InteractionType::CHOICE === $this->informationRequest->getType()) {
            $text .= "\n".$this->formatChoices(
                $this->informationRequest->getChoices(),
                $this->informationRequest->getChoiceShortcuts()
            );
        }

        // print the default if exist
        if ($this->hasDefault()) {
            $defaultVal = $this->getDefault();
            if (\is_bool($defaultVal)) {
                $defaultVal = true === $defaultVal ? 'true' : 'false';
            }

            $text .= ' (default: <info>'.$defaultVal.'</info>)';
        }

        return $text.': ';
    }

    /**
     * @param string[] $choices
     * @param string[] $shortcuts
     */
    public function formatChoices(array $choices, array $shortcuts): string
    {
        if (\count($shortcuts) > 0) {
            $shortcuts = array_flip($shortcuts);
            foreach ($shortcuts as $choice => $shortcut) {
                $shortcuts[$choice] = '<info>'.$shortcut.'</info>';
            }

            foreach ($choices as $pos => $choice) {
                $choices[$pos] = '['.$shortcuts[$choice].'] '.$choice;
            }
        }

        $text = '    '.implode(PHP_EOL.'    ', $choices);

        return $text."\nYour choice";
    }

    public function hasDefault(): bool
    {
        return null !== $this->informationRequest->getDefault();
    }

    public function getDefault(): bool|float|int|string|null
    {
        $default = $this->informationRequest->getDefault();
        if (\count($shortcuts = $this->informationRequest->getChoiceShortcuts()) > 0) {
            foreach ($shortcuts as $shortcut => $value) {
                if ($default === $value) {
                    return $shortcut;
                }
            }
        }

        return $default;
    }

    public function isHiddenAnswer(): bool
    {
        return $this->informationRequest->isHiddenAnswer();
    }

    public function getValidator(): callable
    {
        return $this->validate(...);
    }

    public function validate(mixed $value): mixed
    {
        // Replace potential shortcuts
        if (\count($shortcuts = $this->informationRequest->getChoiceShortcuts()) > 0) {
            if ((\is_string($value) || \is_int($value)) && \array_key_exists($value, $shortcuts)) {
                $value = $shortcuts[$value];
            } else {
                throw new RelazyException('Please select a value in '.json_encode(array_keys($shortcuts), JSON_THROW_ON_ERROR));
            }
        }

        // Validation
        return $this->informationRequest->validate($value);
    }
}
