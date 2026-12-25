# Deployment, monitoring and backups

The Docker files were written but could not be run where this was built. Try them on a staging server first.

## First deployment

A server with 2 CPUs and 4 GB of memory, Docker, and a domain pointing to it.

```bash
cp .env.production.example .env.production      # fill in every value you use
openssl rand -base64 32                         # APP_KEY=base64:<this>
alias dc='docker compose -f docker-compose.prod.yml --env-file .env.production'
dc up -d --build
dc exec api php artisan migrate --force
dc exec api php artisan db:seed --force         # categories, roles, attributes; no sample products
dc exec api php artisan shop:create-admin you@example.com --name="Your Name"
```

Caddy gets the HTTPS certificate by itself. Then sign in at `/admin` and complete Shop settings and Delivery areas. With no delivery area, only store pickup works.

## Updating

```bash
./scripts/backup.sh && git pull && dc up -d --build && dc exec api php artisan migrate --force
```

## Monitoring

- `https://YOUR-DOMAIN/` for the site; `dc exec api php artisan about` for the API. Point an uptime service at the home page.
- `dc logs -f api worker scheduler` for errors.
- `dc exec api php artisan queue:failed` lists emails or messages that failed; `queue:retry all` sends them again.
- **Error tracking is not set up.** Adding Sentry (`sentry/sentry-laravel`, `@sentry/nextjs`) is recommended before launch.

## Photos in object storage

Photos are kept on the server by default. For S3-compatible storage run `composer require league/flysystem-aws-s3-v3`, set `MEDIA_DISK=s3` and the `AWS_*` values, and copy existing files across.

## Backups

```bash
./scripts/backup.sh                                               # database and uploads, keeps 14 days
0 1 * * * cd /path/to/site && ./scripts/backup.sh >> backup.log 2>&1    # nightly, in crontab
```

Copy the `backups` folder to another place every day. A backup on the same server does not survive losing the server. Store `.env.production` separately and safely.

## Restoring

```bash
dc stop api worker scheduler web
dc exec -T db sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' < backups/db-DATE.dump
dc start api
dc exec -T api tar -C storage/app -xzf - < backups/files-DATE.tar.gz
dc up -d
```

Practise a restore on a test server before launch, and every few months.
