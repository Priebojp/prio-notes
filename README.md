# Prio Notes

Personal task & notes app: tasks per company/project, priority columns with
limited capacity (P1 max 3, P2 max 7), deadlines, time tracking, a daily e-mail
digest, free-form notes that turn into tasks, and tasks that Claude Code works
on by itself through a runner on your own computer. Installable as a PWA.

## Layout

A regular Laravel 13 app (Livewire 4 + Flux) in the repository root, plus `runner/` with
`prio-runner.php`, which runs on your PC and executes AI tasks with Claude Code.

## Local development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed   # demo user: test@example.com / password
composer run dev             # http://localhost:8000
```

Flux Pro is required: Composer needs credentials for `composer.fluxui.dev`
(locally in `~/.config/composer/auth.json`; on Forge add them under the site's
Composer credentials before the first deploy).

Tests: `./vendor/bin/pest` · static analysis: `./vendor/bin/phpstan analyse`

## Notes

`/notes`: write straight into the app. A note is stamped with the date and time it was
started, saves itself while you type and may mix several projects (a line such as `bikeup:`
applies to what follows; otherwise the project is inferred). "Spracovať na úlohy" queues
`ProcessNote` → `App\Notes\ClaudeNoteProcessor` (Claude API, structured output), which proposes
tasks with a project, a priority and **who does it**: `me` or `ai`. Nothing becomes a task
until you accept it; processing again keeps what you already accepted or dismissed.
A note marked *Súkromná* is never sent to the AI (passwords, keys).

Needs `ANTHROPIC_API_KEY` in `.env` and a running queue worker.

## AI tasks and the runner

A task has an assignee: you or the AI (task editor → "Kto to spraví"). Open AI tasks whose
project has a repository folder (Project → settings → "Priečinok repozitára na tvojom PC")
are picked up by the runner, one at a time, in priority order.

```bash
php runner/prio-runner.php setup   # once: app address + token (Settings → Runner)
php runner/prio-runner.php check   # token, claude, repository folders
php runner/prio-runner.php         # waits for tasks; `once` does a single one
```

For each task the runner (`runner/prio-runner.php`, no dependencies besides PHP + curl + git):

1. skips it for 10 minutes if the repository has uncommitted changes,
2. creates or reuses the branch `ai/task-<id>-<slug>` from the branch you are on,
3. runs `claude -p` there with the assignment (`App\Runs\RunPrompt`) under your Claude Code
   login (the subscription; `ANTHROPIC_API_KEY` is removed from its environment),
4. commits whatever was left uncommitted, switches the repository back to your branch,
5. sends the report to the app: what was done and why, changed files, what was verified,
   what is left for you, whether it is ready to deploy and what deploying needs.

Results are on `/ai`: accept ("Úloha je hotová"), keep the task open, or write an answer /
correction and run it again (it continues on the same branch, and in the same Claude session
when it had stopped to ask you something).

Safety, all enforced on your machine rather than by the server: the runner only works in
folders under `allowed_roots`, never pushes or merges, and tells Claude Code not to deploy or
touch remote systems. The permission mode is `auto` by default (`~/.config/prio-runner/config.json`,
together with `model`, `timeout_minutes`, `poll_seconds`); do not set `bypassPermissions`.
Anyone who can create AI tasks in your account can make Claude Code act in your repositories,
so keep two-factor login on.

To keep it running in the background, a systemd user unit works well
(`~/.config/systemd/user/prio-runner.service`, then `systemctl --user enable --now prio-runner`):

```ini
[Unit]
Description=Prio Notes runner

[Service]
ExecStart=/usr/bin/php %h/PhpstormProjects/prio-notes/runner/prio-runner.php
Restart=on-failure
RestartSec=30

[Install]
WantedBy=default.target
```

## Meetings

Paste the notes or transcript that Google Meet wrote for the meeting → `SummarizeMeeting` job
(Claude via the official PHP SDK, structured output: minutes, decisions, open questions,
suggested tasks). Suggestions become tasks only after the user accepts them, through the same
priority rules as everything else.

Recording and transcription were removed. Meetings recorded earlier keep their transcript and
minutes; their audio files are deleted after `MEETINGS_AUDIO_RETENTION_DAYS`
(`meetings:prune-audio`, daily).

## Install as an app (PWA)

The site has a web manifest and a small service worker (`public/sw.js`, offline page only;
nothing private is cached). In Chrome on Android: menu → "Pridať na plochu" / "Inštalovať
aplikáciu"; on desktop the install icon in the address bar. The installed app has shortcuts
for a new note and the AI tasks.

## Daily e-mail

`App\Digest\DigestBuilder` collects what is due (same ranking as the dashboard), upcoming
deadlines, meetings with unreviewed suggestions and yesterday's tracked time; `digest:send`
mails it once a day after each user's chosen time (Settings → Denný e-mail, with a test button).
Locally mail goes to the log (`MAIL_MAILER=log`); in production set the SMTP `MAIL_*` variables
and `MAIL_FROM_ADDRESS`.

## Deploying on Forge

Site `notes.prieboj.sk`, an ordinary Laravel site deployed by Forge's own deploy script:

- **Web directory**: `/public`
- **Composer credentials** (Settings → Composer): `composer.fluxui.dev`, your Flux account e-mail + license key
- **Deploy script**: Forge's default for a Laravel site. It has to build the assets
  (`npm ci && npm run build`; `public/build` is not in git), run `artisan migrate --force` and
  `artisan queue:restart`, so the queue worker picks up the new code.
- **Environment** (Settings → Environment): production values, see `.env.example`;
  set `REGISTRATION_ENABLED=true` only until you have registered your account
  (`APP_URL=https://notes.prieboj.sk`, `APP_ENV=production`, `APP_DEBUG=false`, MySQL `DB_*`,
  SMTP `MAIL_*`, `ANTHROPIC_API_KEY`, `DB_QUEUE_RETRY_AFTER=1300`)
- **Queue worker** (Processes → background process): working directory
  `/home/forge/notes.prieboj.sk`, command
  `php8.4 artisan queue:work database --timeout=1200 --tries=2 --sleep=3`
- **Scheduler** (Processes → Scheduler, every minute):
  `php8.4 /home/forge/notes.prieboj.sk/artisan schedule:run`
- **SSL**: Let's Encrypt certificate for the domain (installing the PWA requires https)

### Moving a site that was deployed from `server/`

The app used to live in `server/` and was deployed by a script in the repository
(`deploy/forge-deploy.sh`, now removed). For a site set up that way, do this once:

1. Site → Deployments: replace the deploy script with Forge's default (it must not call
   `deploy/forge-deploy.sh` any more), see above for what it has to do.
2. Site → Settings: web directory `/public` (and root directory `/` if it was `/server`).
3. On the server, before the first deploy, carry over what git does not track:
   ```bash
   cd /home/forge/notes.prieboj.sk
   [ -e .env ] || cp -L server/.env .env
   mkdir -p storage/app && cp -an server/storage/app/. storage/app/
   ```
4. Deploy.
5. Queue worker: working directory `/home/forge/notes.prieboj.sk`, then restart it.
6. Scheduler: `php8.4 /home/forge/notes.prieboj.sk/artisan schedule:run`.

When the site works, delete what is left of the old folder on the server: `rm -rf server`.

## Priority rules

All priority changes go through `App\Services\PriorityBoard`:

- each priority is an ordered column; P1 and P2 have a capacity (`PRIO_P1_CAPACITY`, `PRIO_P2_CAPACITY`)
- moving a task into a full column requires choosing which occupant drops one level;
  the incoming task takes its spot, and if the lower column is full too its last task cascades down
- "what's urgent now" (dashboard, later widget + e-mail) is `App\Services\UrgencyRanker`:
  overdue/today → P1 → due within 3 days → P2 → P3 → backlog

## Roadmap

1. ✅ Companies, projects, tasks, priority board
2. ✅ Time tracking (one running timer, manual entries, weekly/monthly report)
3. ✅ Meetings: minutes + suggested tasks (Claude); recording and transcription were removed again in step 9
4. ✅ Daily e-mail digest (per-user time, weekends optional; `digest:send` runs every minute, sends once a day)
5. ✅ NativePHP Android app (urgent list, timer, quick add, meeting recording); removed in step 9
6. ✅ Android home-screen widget; removed with the app
7. ✅ Notes written in the app → suggested tasks, marked for me or for the AI
8. ✅ AI tasks: local runner + Claude Code, results and re-runs on `/ai`
9. ✅ Meetings from pasted Google Meet text; PWA instead of the phone app; one Laravel app in the repository root
