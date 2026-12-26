<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Meetings\ClaudeSummarizer;
use App\Meetings\Contracts\Summarizer;
use App\Meetings\Contracts\Transcriber;
use App\Meetings\ElevenLabsTranscriber;
use App\Notes\ClaudeNoteProcessor;
use App\Notes\Contracts\NoteProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Transcriber::class, fn () => new ElevenLabsTranscriber(
            config('services.elevenlabs.key'),
            config('services.elevenlabs.stt_model'),
        ));

        $this->app->bind(Summarizer::class, fn () => new ClaudeSummarizer(
            $this->anthropicClient(),
            config('services.anthropic.model'),
            config('services.anthropic.effort'),
        ));

        $this->app->bind(NoteProcessor::class, fn () => new ClaudeNoteProcessor(
            $this->anthropicClient(),
            config('services.anthropic.model'),
            config('services.anthropic.effort'),
        ));
    }

    private function anthropicClient(): ?AnthropicClient
    {
        return filled($key = config('services.anthropic.key'))
            ? new AnthropicClient(apiKey: $key, requestOptions: ['timeout' => 600])
            : null;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
