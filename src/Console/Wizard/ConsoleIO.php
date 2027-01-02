<?php

namespace Refit\Console\Wizard;

use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * Symfony console fallback for apps without laravel/prompts.
 */
final class ConsoleIO implements WizardIO
{
    public function __construct(
        private InputInterface $input,
        private OutputInterface $output,
    ) {}

    public function select(string $prompt, array $options, ?string $default = null): string
    {
        $helper = new QuestionHelper;
        $question = new ChoiceQuestion($prompt, $options, $default ?? array_key_first($options));
        $question->setMaxAttempts(3);

        return (string) $helper->ask($this->input, $this->output, $question);
    }

    public function confirm(string $question, bool $default = false): bool
    {
        $helper = new QuestionHelper;

        return (bool) $helper->ask($this->input, $this->output, new ConfirmationQuestion($question.' ', $default));
    }
}
