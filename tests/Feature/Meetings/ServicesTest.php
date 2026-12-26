<?php

use Anthropic\Client;
use App\Enums\Priority;
use App\Meetings\ClaudeSummarizer;
use App\Models\Meeting;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/**
 * @param  array<string, mixed>  $message
 * @param  array<int, mixed>  $history
 */
function claudeWithResponse(array $message, array &$history): Client
{
    $stack = HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], json_encode($message)),
    ]));
    $stack->push(Middleware::history($history));

    return new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);
}

function claudeMessage(string $text, string $stopReason = 'end_turn'): array
{
    return [
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => $text, 'citations' => null]],
        'stop_reason' => $stopReason, 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ];
}

it('asks Claude for structured minutes and parses them', function () {
    $this->travelTo('2026-11-04 10:00');
    $meeting = Meeting::factory()->ready()->create(['title' => 'Web', 'held_at' => '2026-11-04 09:00']);
    $history = [];
    $client = claudeWithResponse(claudeMessage(json_encode([
        'title' => 'Redizajn webu',
        'summary' => "Prebrali sme web.\n\n### Ponuka\n- do piatku",
        'decisions' => ['Ponuka pôjde do piatku.'],
        'open_questions' => [],
        'action_items' => [
            ['title' => 'Poslať ponuku', 'notes' => 'Klient čaká.', 'owner' => 'Rečník 2', 'due_date' => '2026-11-06', 'priority' => 2],
            ['title' => 'Zistiť hosting', 'notes' => null, 'owner' => null, 'due_date' => 'piatok', 'priority' => 9],
        ],
    ])), $history);

    $notes = (new ClaudeSummarizer($client, 'claude-opus-5-5', 'medium'))->summarize($meeting);

    expect($notes->title)->toBe('Redizajn webu')
        ->and($notes->decisions)->toBe(['Ponuka pôjde do piatku.'])
        ->and($notes->actionItems)->toHaveCount(2)
        ->and($notes->actionItems[0]->dueDate)->toBe('2026-11-06')
        ->and($notes->actionItems[0]->priority)->toBe(Priority::P2)
        ->and($notes->actionItems[1]->dueDate)->toBeNull()
        ->and($notes->actionItems[1]->priority)->toBe(Priority::P3);

    $request = $history[0]['request'];
    $body = json_decode((string) $request->getBody(), true);

    expect((string) $request->getUri())->toContain('/v1/messages')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer test-key')
        ->and($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['output_config']['effort'])->toBe('medium')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['messages'][0]['content'])->toContain('Date: 2026-11-04 (Wednesday)')
        ->toContain('[00:04] Rečník 2: Do piatku pošlem ponuku.');
});

it('sends pasted Google Meet text instead of a transcript', function () {
    $meeting = Meeting::factory()->create(['title' => 'Web', 'held_at' => '2026-11-04 09:00', 'source_text' => "Poznámky od Gemini\nJano pošle ponuku do piatku."]);

    $prompt = (new ClaudeSummarizer(null, 'claude-opus-5-5', 'medium'))->prompt($meeting);

    expect($prompt)->toContain('Date: 2026-11-04 (Wednesday)')
        ->toContain("<pasted_notes>\nPoznámky od Gemini\nJano pošle ponuku do piatku.\n</pasted_notes>")
        ->not->toContain('<transcript>');
});

it('reports a refusal instead of parsing it', function () {
    $history = [];
    $client = claudeWithResponse(claudeMessage('', 'refusal'), $history);

    (new ClaudeSummarizer($client, 'claude-opus-5-5', 'medium'))->summarize(Meeting::factory()->ready()->create());
})->throws(RuntimeException::class, 'odmietol');

it('fails clearly without an Anthropic key', function () {
    (new ClaudeSummarizer(null, 'claude-opus-5-5', 'medium'))->summarize(Meeting::factory()->ready()->create());
})->throws(RuntimeException::class, 'ANTHROPIC_API_KEY');
