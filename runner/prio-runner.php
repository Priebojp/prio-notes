#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Prio Notes runner.
 *
 * Runs on your own computer. It asks the Prio Notes app for the next task
 * marked "AI", runs Claude Code on it in the project's repository (on a
 * branch of its own) and sends back a report of what happened.
 *
 *   php prio-runner.php setup    ask for the app address and token, save the config
 *   php prio-runner.php check    verify the config, the token, claude and the repositories
 *   php prio-runner.php          run and wait for tasks (Ctrl+C stops it)
 *   php prio-runner.php once     do at most one task and exit
 *
 * Needs PHP 8.2+ with curl, git, and Claude Code logged in (`claude` then /login).
 * No Composer packages; the file is meant to be read and changed.
 */

// What Claude Code is told on top of the task, whatever the app sends.
const GUARD_RULES = <<<'TXT'
You were started by the Prio Notes runner and work unattended; nobody can answer questions while you work.

Hard rules for this run:
- Work only inside the current repository directory.
- Commit your changes on the current branch. Never push, never merge, never switch, rename or delete branches, never rewrite existing commits.
- Never deploy and never run anything against production or other remote systems: no ssh, no remote databases, no deploy scripts, no changes in external services.
- Do not send e-mails or messages and do not call paid external APIs.
- Do not put secrets (values from .env, keys, passwords, tokens) into commits or into your report.
- Do not install global packages or change files outside the repository.
If the task cannot be done without breaking one of these rules, do the part you can and say what is left for the user under next_steps.
TXT;

// The shape of the report; Claude Code's final answer must match it.
const REPORT_SCHEMA = [
    'type' => 'object',
    'additionalProperties' => false,
    'required' => ['status', 'summary', 'changes', 'verification', 'next_steps', 'deploy_ready', 'deploy_notes', 'question'],
    'properties' => [
        'status' => [
            'type' => 'string',
            'enum' => ['done', 'needs_input', 'failed'],
            'description' => 'done = úloha je spravená (alebo otázka zodpovedaná). needs_input = bez odpovede používateľa sa nedá pokračovať. failed = skúsil si to, ale nepodarilo sa.',
        ],
        'summary' => [
            'type' => 'string',
            'description' => 'Podrobné zhrnutie v Markdowne, po slovensky: čo si zistil, čo si spravil a prečo práve takto. Niekoľko odsekov alebo odrážok, nie jedna veta.',
        ],
        'changes' => [
            'type' => 'string',
            'description' => 'Zoznam zmenených súborov v Markdowne, pri každom jednou až dvoma vetami, čo sa v ňom zmenilo. Prázdny reťazec, ak sa nič nemenilo.',
        ],
        'verification' => [
            'type' => 'string',
            'description' => 'Čo si overil a ako: spustené príkazy (testy, statická analýza) a ich výsledok vrátane počtov, a čo si overiť nevedel.',
        ],
        'next_steps' => [
            'type' => 'string',
            'description' => 'Čo má spraviť používateľ: čo skontrolovať, ručné kroky, rozhodnutia, veci mimo zadania, ktoré si si všimol. Prázdny reťazec, ak nič.',
        ],
        'deploy_ready' => [
            'type' => 'boolean',
            'description' => 'true, ak sa vetva dá po kontrole zlúčiť a nasadiť; false, ak ešte niečo chýba alebo sa nič nemenilo.',
        ],
        'deploy_notes' => [
            'type' => 'string',
            'description' => 'Čo nasadenie vyžaduje: migrácie, príkazy, zmeny v .env, poradie krokov, riziká. Ak deploy_ready je false, prečo.',
        ],
        'question' => [
            'type' => ['string', 'null'],
            'description' => 'Pri needs_input jedna konkrétna otázka na používateľa, inak null.',
        ],
    ],
];

final class Stop extends RuntimeException {}

final class Runner
{
    private bool $stopping = false;

    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    public function requestStop(): void
    {
        $this->stopping = true;
    }

    public function loop(bool $once): int
    {
        $this->log('Runner beží pre '.$this->config['url'].' (režim oprávnení: '.$this->config['permission_mode'].'). Ctrl+C ho zastaví.');

        while (! $this->stopping) {
            $worked = false;

            try {
                [$status, $body] = $this->api('POST', 'runner/claim', ['runner' => gethostname() ?: 'runner']);

                if ($status === 200 && isset($body['run'])) {
                    $worked = true;
                    $this->work($body['run']);
                } elseif ($status === 401) {
                    $this->log('Token appka odmietla (401). Spusti `setup` s novým tokenom.');

                    return 1;
                } elseif ($status !== 204) {
                    $this->log("Appka odpovedala {$status}, skúsim to neskôr.");
                }
            } catch (Stop) {
                break;
            } catch (Throwable $e) {
                $this->log('Chyba: '.$e->getMessage());
            }

            if ($once) {
                if (! $worked) {
                    $this->log('Vo fronte nie je nič.');
                }
                break;
            }

            // Straight on to the next task after finishing one, otherwise wait.
            $this->sleep($worked ? 2 : (int) $this->config['poll_seconds']);
        }

        $this->log('Runner skončil.');

        return 0;
    }

    /** @param array<string, mixed> $run */
    private function work(array $run): void
    {
        $id = (int) $run['id'];
        $title = (string) ($run['task']['title'] ?? '');
        $this->log("Úloha #{$run['task']['id']} „{$title}“ ({$run['project']['name']}), beh {$id}.");

        $repo = $this->repository((string) ($run['project']['repo_path'] ?? ''));
        if (is_string($repo['error'] ?? null)) {
            $this->finish($id, ['status' => 'failed', 'error' => $repo['error']]);

            return;
        }
        $repo = $repo['path'];

        if (trim($this->git($repo, ['status', '--porcelain'])[1]) !== '') {
            $this->defer($id, "V repozitári {$repo} sú necommitnuté alebo nesledované zmeny.");

            return;
        }

        $current = trim($this->git($repo, ['rev-parse', '--abbrev-ref', 'HEAD'])[1]);
        if ($current === '' || $current === 'HEAD') {
            $this->defer($id, "Repozitár {$repo} nie je na žiadnej vetve (detached HEAD).");

            return;
        }

        $branch = preg_match('~^ai/[A-Za-z0-9][A-Za-z0-9._/-]*$~', (string) $run['branch']) ? $run['branch'] : 'ai/task-'.(int) $run['task']['id'];
        $exists = $this->git($repo, ['rev-parse', '--verify', '--quiet', 'refs/heads/'.$branch])[0] === 0;

        // The branch the work started from is remembered in the repo's git config.
        $base = $current;
        if (str_starts_with($current, 'ai/')) {
            $remembered = trim($this->git($repo, ['config', '--get', "branch.{$current}.prio-base"])[1]);
            if ($current !== $branch || $remembered === '') {
                $this->defer($id, "Repozitár {$repo} ostal na vetve {$current} po prerušenom behu. Prepni ho späť na svoju vetvu.");

                return;
            }
            $base = $remembered;
        }

        if ($current !== $branch) {
            [$code, $out] = $this->git($repo, $exists ? ['switch', $branch] : ['switch', '-c', $branch]);
            if ($code !== 0) {
                $this->finish($id, ['status' => 'failed', 'error' => "Nepodarilo sa prepnúť na vetvu {$branch}: {$out}"]);

                return;
            }
        }
        $this->git($repo, ['config', "branch.{$branch}.prio-base", $base]);

        $started = time();
        $report = [];

        try {
            $report = $this->runClaude($id, $repo, (string) $run['prompt'], $run['resume_session_id'] ?? null);
        } catch (Stop $e) {
            $report = ['status' => 'failed', 'error' => 'Runner bol počas behu zastavený. Rozpracované zmeny ostali na vetve.'];
            $this->stopping = true;
        } catch (Throwable $e) {
            $report = ['status' => 'failed', 'error' => $e->getMessage()];
        }

        $problems = [];

        // Anything Claude left uncommitted goes onto the task branch, so the base branch stays clean.
        if (trim($this->git($repo, ['status', '--porcelain'])[1]) !== '') {
            $this->git($repo, ['add', '-A']);
            [$code, $out] = $this->git($repo, ['commit', '-m', "AI: {$title} (úloha #{$run['task']['id']}, necommitnutý zvyšok)"]);
            if ($code !== 0) {
                $problems[] = "Zvyšné zmeny sa nepodarilo commitnúť: {$out}";
            }
        }

        $commits = array_values(array_filter(explode("\n", trim($this->git($repo, ['log', '--format=%h %s', '--max-count=100', "{$base}..{$branch}"])[1]))));

        [$code, $out] = $this->git($repo, ['switch', $base]);
        if ($code !== 0) {
            $problems[] = "Repozitár sa nepodarilo vrátiť na vetvu {$base}: {$out}";
        } elseif ($commits === []) {
            // Nothing was changed (analysis, a question): do not leave an empty branch behind.
            $this->git($repo, ['branch', '-d', $branch]);
            $this->git($repo, ['config', '--unset', "branch.{$branch}.prio-base"]);
        }

        if ($problems !== []) {
            $report['error'] = trim(($report['error'] ?? '')."\n".implode("\n", $problems));
        }

        $this->finish($id, $report + [
            'branch' => $commits === [] ? null : $branch,
            'base_branch' => $base,
            'commits' => $commits,
            'duration_seconds' => time() - $started,
        ]);
    }

    /**
     * @return array<string, mixed> the report fields
     */
    private function runClaude(int $runId, string $repo, string $prompt, ?string $resume): array
    {
        $command = [
            $this->config['claude_bin'], '-p',
            '--output-format', 'json',
            '--json-schema', json_encode(REPORT_SCHEMA, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            '--permission-mode', $this->config['permission_mode'],
            '--append-system-prompt', GUARD_RULES,
        ];
        if (! empty($this->config['model'])) {
            array_push($command, '--model', $this->config['model']);
        }

        [$code, $stdout, $stderr] = $this->execClaude($runId, $resume ? [...$command, '--resume', $resume] : $command, $repo, $prompt);

        if ($code !== 0 && $resume) {
            // The earlier session may be gone (other machine, cleaned up): start a fresh one.
            $this->log('Pokračovanie v pôvodnej session zlyhalo, púšťam novú.');
            [$code, $stdout, $stderr] = $this->execClaude($runId, $command, $repo, $prompt);
        }

        @file_put_contents(stateDir()."/run-{$runId}.json", $stdout);

        $output = json_decode($stdout, true);
        if (is_array($output) && array_is_list($output)) {
            $output = end($output) ?: null;
        }

        if (! is_array($output)) {
            return ['status' => 'failed', 'error' => "Claude Code skončil s kódom {$code} bez čitateľného výsledku.\n".mb_substr(trim($stderr ?: $stdout), -2000)];
        }

        $report = $output['structured_output'] ?? json_decode((string) ($output['result'] ?? ''), true);
        $session = ['session_id' => $output['session_id'] ?? null];

        if (! is_array($report) || ! isset($report['status'])) {
            return $session + [
                'status' => ($output['is_error'] ?? false) || $code !== 0 ? 'failed' : 'done',
                'summary' => (string) ($output['result'] ?? ''),
                'error' => 'Claude Code nevrátil správu v dohodnutom tvare'.(isset($output['subtype']) ? " ({$output['subtype']})" : '').'.',
            ];
        }

        return $session + array_intersect_key($report, REPORT_SCHEMA['properties']);
    }

    /**
     * @param  list<string>  $command
     * @return array{int, string, string} exit code, stdout, stderr
     */
    private function execClaude(int $runId, array $command, string $repo, string $prompt): array
    {
        $env = getenv();
        if ($this->config['use_subscription']) {
            // With an API key in the environment `claude -p` would bill the key instead of the subscription.
            unset($env['ANTHROPIC_API_KEY'], $env['ANTHROPIC_AUTH_TOKEN']);
        }

        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repo, $env);
        if (! is_resource($process)) {
            throw new RuntimeException('Nepodarilo sa spustiť '.$this->config['claude_bin'].'.');
        }

        fwrite($pipes[0], $prompt);
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = $stderr = '';
        $deadline = time() + 60 * (int) $this->config['timeout_minutes'];
        $nextBeat = time() + 60;

        while (true) {
            $read = array_filter([$pipes[1], $pipes[2]], fn ($pipe) => ! feof($pipe));
            if ($read === []) {
                break;
            }
            $write = $except = null;
            if (@stream_select($read, $write, $except, 5) > 0) {
                foreach ($read as $pipe) {
                    $chunk = (string) fread($pipe, 65536);
                    $pipe === $pipes[1] ? $stdout .= $chunk : $stderr .= $chunk;
                }
            }

            if (time() >= $nextBeat) {
                $nextBeat = time() + 60;
                try {
                    $this->api('POST', "runner/runs/{$runId}/heartbeat");
                } catch (Throwable) {
                    // The app being unreachable for a moment must not stop the work.
                }
            }

            if ($this->stopping || time() >= $deadline) {
                proc_terminate($process);
                sleep(2);
                proc_terminate($process, 9);
                proc_close($process);

                if ($this->stopping) {
                    throw new Stop;
                }
                throw new RuntimeException("Beh prekročil limit {$this->config['timeout_minutes']} minút a bol ukončený. Rozpracované zmeny ostali na vetve.");
            }
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    /** @return array{path: string}|array{error: string} */
    private function repository(string $path): array
    {
        $real = $path === '' ? false : realpath($path);

        if ($real === false || ! is_dir($real)) {
            return ['error' => "Priečinok repozitára „{$path}“ na tomto počítači neexistuje. Oprav ho v nastaveniach projektu."];
        }

        $allowed = false;
        foreach ($this->config['allowed_roots'] as $root) {
            $root = realpath((string) $root);
            if ($root !== false && ($real === $root || str_starts_with($real, rtrim($root, '/').'/'))) {
                $allowed = true;
            }
        }
        if (! $allowed) {
            return ['error' => "Priečinok {$real} nie je medzi povolenými (allowed_roots v ".configFile().').'];
        }

        if ($this->git($real, ['rev-parse', '--show-toplevel'])[0] !== 0) {
            return ['error' => "Priečinok {$real} nie je git repozitár."];
        }

        return ['path' => $real];
    }

    /**
     * @param  list<string>  $args
     * @return array{int, string} exit code, combined output
     */
    private function git(string $repo, array $args): array
    {
        $process = proc_open(['git', '-C', $repo, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return [1, 'git sa nepodarilo spustiť'];
        }
        $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $out];
    }

    private function defer(int $runId, string $reason): void
    {
        $this->log("Odkladám: {$reason}");
        $this->api('POST', "runner/runs/{$runId}/defer", ['reason' => $reason]);
    }

    /** @param array<string, mixed> $report */
    private function finish(int $runId, array $report): void
    {
        $report = array_filter($report, fn ($value) => $value !== null && $value !== '' && $value !== []);
        $this->log('Výsledok: '.$report['status'].(isset($report['error']) ? ' ('.strtok($report['error'], "\n").')' : ''));

        // The report is worth more than the request: keep it and retry if the app is unreachable.
        @file_put_contents(stateDir()."/report-{$runId}.json", json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                [$status, $body] = $this->api('POST', "runner/runs/{$runId}/finish", $report);
                if ($status < 300) {
                    return;
                }
                $this->log("Zápis výsledku zlyhal ({$status}): ".json_encode($body, JSON_UNESCAPED_UNICODE));
                if ($status < 500) {
                    return;
                }
            } catch (Throwable $e) {
                $this->log('Zápis výsledku zlyhal: '.$e->getMessage());
            }
            sleep(10 * $attempt);
        }

        $this->log('Výsledok sa nepodarilo odoslať, ostal v '.stateDir()."/report-{$runId}.json");
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{int, array<string, mixed>|null}
     */
    public function api(string $method, string $path, ?array $body = null): array
    {
        $curl = curl_init(rtrim($this->config['url'], '/').'/api/'.$path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer '.$this->config['token'],
                'Accept: application/json',
                'Content-Type: application/json',
            ],
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }

        $response = curl_exec($curl);
        if ($response === false) {
            throw new RuntimeException('Appka je nedostupná: '.curl_error($curl));
        }

        $decoded = json_decode((string) $response, true);

        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), is_array($decoded) ? $decoded : null];
    }

    private function sleep(int $seconds): void
    {
        for ($i = 0; $i < $seconds && ! $this->stopping; $i++) {
            sleep(1);
        }
    }

    public function log(string $message): void
    {
        echo '['.date('Y-m-d H:i:s').'] '.$message.PHP_EOL;
    }
}

function configFile(): string
{
    $base = getenv('XDG_CONFIG_HOME') ?: (getenv('HOME') ?: '.').'/.config';

    return $base.'/prio-runner/config.json';
}

function stateDir(): string
{
    $dir = (getenv('XDG_STATE_HOME') ?: (getenv('HOME') ?: '.').'/.local/state').'/prio-runner';
    if (! is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    return $dir;
}

/** @return array<string, mixed> */
function loadConfig(): array
{
    $file = configFile();
    $config = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

    if (! is_array($config) || empty($config['url']) || empty($config['token'])) {
        fwrite(STDERR, "Chýba nastavenie ({$file}). Spusti: php ".basename(__FILE__)." setup\n");
        exit(1);
    }

    return $config + [
        'allowed_roots' => [dirname(__DIR__, 2)],
        // auto: Claude Code decides alone and blocks risky actions. Never use bypassPermissions here.
        'permission_mode' => 'auto',
        'model' => null,
        'poll_seconds' => 30,
        'timeout_minutes' => 60,
        'use_subscription' => true,
        'claude_bin' => 'claude',
    ];
}

function ask(string $question, string $default = '', bool $hidden = false): string
{
    echo $question.($default !== '' ? " [{$default}]" : '').': ';
    if ($hidden) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $answer = trim((string) fgets(STDIN));
    if ($hidden) {
        shell_exec('stty echo 2>/dev/null');
        echo PHP_EOL;
    }

    return $answer === '' ? $default : $answer;
}

function setup(): int
{
    $file = configFile();
    $old = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

    $config = $old;
    $config['url'] = rtrim(ask('Adresa appky', $old['url'] ?? 'https://notes.prieboj.sk'), '/');
    $token = ask('Token (Nastavenia → Runner; nezobrazuje sa'.(isset($old['token']) ? ', Enter nechá pôvodný' : '').')', '', hidden: true);
    $config['token'] = $token !== '' ? $token : ($old['token'] ?? '');
    $roots = ask('Priečinky, v ktorých smie pracovať (oddelené čiarkou)', implode(',', $old['allowed_roots'] ?? [dirname(__DIR__, 2)]));
    $config['allowed_roots'] = array_values(array_filter(array_map('trim', explode(',', $roots))));

    if ($config['token'] === '') {
        fwrite(STDERR, "Bez tokenu to nepôjde.\n");

        return 1;
    }

    if (! is_dir(dirname($file))) {
        mkdir(dirname($file), 0700, true);
    }
    file_put_contents($file, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    chmod($file, 0600);
    echo "Uložené do {$file}\n\n";

    return check();
}

function check(): int
{
    $config = loadConfig();
    $runner = new Runner($config);
    $ok = true;

    try {
        [$status, $body] = $runner->api('GET', 'projects');
        if ($status === 200) {
            echo "✔ Appka {$config['url']} odpovedá, token platí.\n";
            foreach ($body['data'] ?? $body ?? [] as $project) {
                if (! is_array($project) || empty($project['repo_path'])) {
                    continue;
                }
                $exists = is_dir($project['repo_path']);
                $ok = $ok && $exists;
                echo ($exists ? '  ✔ ' : '  ✘ ').($project['name'] ?? '?').' → '.$project['repo_path'].($exists ? '' : ' (priečinok neexistuje)')."\n";
            }
        } else {
            $ok = false;
            echo "✘ Appka odpovedala {$status}".($status === 401 ? ' (token neplatí)' : '').".\n";
        }
    } catch (Throwable $e) {
        $ok = false;
        echo '✘ '.$e->getMessage()."\n";
    }

    $version = trim((string) shell_exec(escapeshellarg($config['claude_bin']).' --version 2>/dev/null'));
    echo $version !== '' ? "✔ Claude Code {$version}\n" : "✘ Príkaz {$config['claude_bin']} sa nenašiel.\n";
    echo '  Povolené priečinky: '.implode(', ', $config['allowed_roots'])."\n";
    echo "  Režim oprávnení: {$config['permission_mode']}, limit behu: {$config['timeout_minutes']} min.\n";

    return $ok && $version !== '' ? 0 : 1;
}

if (PHP_SAPI !== 'cli') {
    exit(1);
}

// PHP on the command line often has no timezone set and would log in UTC.
if (! ini_get('date.timezone')) {
    $zone = getenv('TZ') ?: (is_file('/etc/timezone') ? trim((string) file_get_contents('/etc/timezone')) : '');
    if ($zone === '' && is_link('/etc/localtime') && preg_match('~zoneinfo/(.+)$~', (string) readlink('/etc/localtime'), $match)) {
        $zone = $match[1];
    }
    if ($zone !== '' && in_array($zone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
        date_default_timezone_set($zone);
    }
}

$command = $argv[1] ?? 'run';

if ($command === 'setup') {
    exit(setup());
}
if ($command === 'check') {
    exit(check());
}
if (! in_array($command, ['run', 'once'], true)) {
    fwrite(STDERR, "Použitie: php prio-runner.php [setup|check|run|once]\n");
    exit(2);
}

$runner = new Runner(loadConfig());

if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = function () use ($runner) {
        $runner->log('Zastavujem…');
        $runner->requestStop();
    };
    pcntl_signal(SIGINT, $stop);
    pcntl_signal(SIGTERM, $stop);
}

exit($runner->loop($command === 'once'));
