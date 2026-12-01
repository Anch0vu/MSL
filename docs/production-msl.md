# Moscow Student's League production

## Layout
- Git source: `/opt/cup-src` (branch `main`)
- Redesign worktree: `/opt/cup-worktrees/msl-redesign` (branch `feat/msl-redesign`)
- Live document root: `/var/www/cup`
- Runtime data: `/var/www/cup-data`
- Full pre-change backup: `/var/backups/msl-20261117T062324Z`

## Bot API
- Контракт: `docs/bot-api.md`, машинная версия: `docs/bot-api.llms.txt`.
- `scripts/deploy-msl.sh` сам выкладывает `api/` из чекаута (конфиги `api/config*.php` остаются с живого сервера) и после переключения прогоняет `php api/migrate.php`; при ошибке миграции — автооткат.
- Токен бота: `php api/index.php bot-token-create --label="..." --kind=telegram --scopes=read,register,apply --days=365`.

## Verify
```bash
cd /opt/cup-worktrees/msl-redesign
npm test
npm run build
bash scripts/smoke-msl.sh
```

## Deploy
```bash
bash /opt/cup-worktrees/msl-redesign/scripts/deploy-msl.sh
bash /opt/cup-worktrees/msl-redesign/scripts/smoke-msl.sh
```

## GitHub Actions on HM

Production deploys run from the HM self-hosted runner. The workflow is
`.github/workflows/deploy-msl.yml`; pushes to `main` and manual runs build,
test, deploy atomically, and execute the production smoke test.

The runner must be registered once with the repository using the label
`msl-hm` (the registration token is short-lived and must not be committed):

```bash
sudo /opt/msl-runner/register.sh '<ONE_TIME_GITHUB_RUNNER_TOKEN>'
```

Verify it is online before merging a release:

```bash
systemctl status actions.runner.Anch0vu-MSL.HM.service --no-pager
```

## Roll back
Read the exact previous directory from `/var/www/.cup-last-rollback`, then:
```bash
prev="$(cat /var/www/.cup-last-rollback)"
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
mv /var/www/cup "/var/www/.cup-bad-$stamp"
mv "$prev" /var/www/cup
```
Do not delete the bad deployment until the cause is known.
