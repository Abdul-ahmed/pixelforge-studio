# Pixelforge Studio

Generate images through the [Pixelforge](https://pixelforge.promptedit.dev/docs) API. You see what an image
will cost before you submit it, pay Pixelforge's price plus 25%, and pay nothing if it fails.

Laravel, Vue and Inertia, with a database queue.

## Run it

You need PHP 8.3+, Composer and Node 22+.

```sh
composer setup            # installs, creates .env, migrates and builds
php artisan serve
php artisan queue:work    # sends requests and stores images
php artisan schedule:work # catches up on missed webhooks
```

Put `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in `.env`. Use a separate key for each environment.
Set the key's webhook URL to `https://<your host>/webhooks/pixelforge`. Pixelforge can't reach `localhost`, so use
a tunnel during development. Without one, the scheduler still picks up results after about two minutes.

Run every check with `composer ci:check`, or only the tests with `php artisan test`.

## How it works

1. `CreateGeneration` saves the request, its estimate and a new idempotency key, then queues a job.
2. `SubmitGeneration` sends it to Pixelforge, waiting for one of the three slots and retrying when told to.
3. A webhook, the reply to our request, or a poll reports the new state. All three go through `ApplyProviderState`.
4. `StoreGenerationImage` saves a copy of the finished image.

## Decisions

**Money is whole nanodollars.** Pixelforge's rates are whole nanodollars per token ($12.50 per 1M is 12,500), so
costs are exact integers. The final cost uses the `usage` and `rates` on the generation itself, not current prices.
The 25% is added to the total. If that ever leaves part of a nanodollar, it rounds up. Pages show four decimals;
hover over a cost to see all nine.

**A missing number stops the charge.** If `usage` or a rate is missing, we raise an error instead of counting zero.
The webhook then gets a 500 and Pixelforge sends it again.

**One place charges users.** `ApplyProviderState` locks the row and ignores anything that arrives after a final
state. Duplicate, late and simultaneous events therefore can't charge twice.

**An event and its effect are saved together.** Event ids are unique, and the record is written in the same
transaction as the change. If the change fails, the record goes too, so the retry isn't mistaken for a duplicate.

**A timeout isn't a failure.** The generation may exist, so we retry with the same key. After the last attempt we
search Pixelforge's list for our id before telling the user it failed.

**Rejections are sorted by whether waiting helps.** 429 and 503 honour `Retry-After` and back off, for up to five
attempts. A blocked prompt, invalid input and the daily limit fail at once with a reason. Waiting for a free slot
doesn't use up an attempt.

**Webhooks aren't guaranteed.** Every minute, `generations:reconcile` asks about anything that has been quiet for
two minutes, and restarts lost jobs and image downloads.

**The page asks the server for estimates**, so the formula exists once.

**Images are private.** They are served through a route that checks the owner. Someone else's image is a 404.

**The public demo has limits**: 6 images a minute and 40 a day per user, 300 a day in total, and 3 new
accounts a day per network address. Pixelforge allows 500 a day. The demo sends no email, so
there is no email verification, and "Forgot your password?" stays hidden until a real `MAIL_MAILER` is set.

**Tested on more than one database.** Development uses SQLite, whose transactions take the write lock at the start
and so do the job of a row lock. The deployed app uses the server's own database, so CI also tests MySQL and PostgreSQL.

## Deploy it

Caddy serves the app through its own PHP-FPM pool, with a queue worker and a scheduler as services. The scripts are
in `deploy/`:

| Script                     | Where it runs                  | Use                                                                  |
| -------------------------- | ------------------------------ | -------------------------------------------------------------------- |
| `check.sh`                 | Server, no sudo                | Shows the PHP version and any name clashes. Changes nothing          |
| `server-setup.sh`          | Server, with sudo              | One-time setup: user, settings, database, services and Caddy site    |
| `release.sh`               | Your computer                  | Builds, tests, uploads and installs a new version                    |
| `pixelforge-studio-deploy` | Server, called by `release.sh` | Installs a version, and goes back to the last one if it is unhealthy |

`release.sh` reads the server from environment variables, so no server details are kept in the code:

```sh
export DEPLOY_SERVER=user@server.example.com
export DEPLOY_HOST=studio.example.com
bash deploy/release.sh --setup   # later versions need no --setup
```

## What I would do next

- Compare our daily provider costs with `GET /v1/usage` automatically, and report any difference.
- Add credit balances: reserve the maximum when submitting, and settle when finished.
- Keep charge records when a user deletes their account. They are currently deleted with it.
- Replace polling with server push if many people use it at once.
