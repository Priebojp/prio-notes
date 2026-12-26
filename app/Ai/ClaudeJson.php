<?php

namespace App\Ai;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AuthenticationException;
use App\Meetings\MissingCredentials;
use RuntimeException;

/**
 * One Claude call that answers with JSON matching a schema (structured
 * outputs), shared by the meeting summarizer and the note processor.
 */
class ClaudeJson
{
    public function __construct(
        private readonly ?Client $client,
        private readonly string $model,
        private readonly string $effort,
    ) {}

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function ask(string $system, string $prompt, array $schema): array
    {
        if ($this->client === null) {
            throw new MissingCredentials('Chýba ANTHROPIC_API_KEY v .env.');
        }

        try {
            $message = $this->client->beta->messages->create(
                model: $this->model,
                maxTokens: 16000,
                system: $system,
                messages: [['role' => 'user', 'content' => $prompt]],
                outputConfig: [
                    'effort' => Effort::from($this->effort),
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                // On a policy refusal, let the API retry on its default fallback model.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException) {
            // A wrong key will not get better by retrying.
            throw new MissingCredentials('Anthropic odmietol API kľúč. Skontroluj ANTHROPIC_API_KEY v .env.');
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Model odmietol spracovať text ('.($message->stopDetails->category ?? 'bez kategórie').').');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('Odpoveď modelu bola príliš dlhá a skončila predčasne.');
        }

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                return json_decode($block->text, true, flags: JSON_THROW_ON_ERROR);
            }
        }

        throw new RuntimeException('Model nevrátil žiadny text.');
    }

    /** A YYYY-MM-DD string, or null for anything else the model wrote. */
    public static function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }
}
