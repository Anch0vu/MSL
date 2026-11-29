<?php
declare(strict_types=1);

/*
 * Bot API v1 — интеграция внешних ботов (Telegram, Discord, VK, любой HTTP-клиент)
 * с аккаунтами, заявками и расписанием лиги.
 *
 * Маршруты:  ?r=bot/v1/...
 * Токен бота: Authorization: Bearer mlb_...   (только SHA-256 в БД)
 * Участник:   X-Msl-User: telegram:123456789   (внешняя личность, привязанная к аккаунту)
 *
 * Документация: docs/bot-api.md, машинная версия: docs/bot-api.llms.txt
 */

const BOT_API_VERSION = '1';
const BOT_PROVIDERS = ['telegram', 'discord', 'vk', 'generic'];
const BOT_SCOPES = ['read', 'register', 'apply', '*'];
const BOT_TOKEN_PREFIX = 'mlb_';

function botFail(int $status, string $slug, string $msg): never
{
    throw new ApiError($status, $msg, $slug);
}

function botTokenRow(string $token): array
{
    try {
        $row = q('SELECT * FROM bot_tokens WHERE token_hash=?', [hash('sha256', $token)])->fetch();
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '42S02') botFail(503, 'not_migrated', 'Bot API не инициализирован: выполните php api/migrate.php');
        throw $e;
    }
    if (!$row) botFail(401, 'bad_token', 'Токен бота не найден');
    if ($row['revoked_at'] !== null) botFail(403, 'revoked', 'Токен бота отозван');
    if ($row['expires_at'] !== null && strtotime((string)$row['expires_at'] . ' UTC') < time()) botFail(403, 'expired', 'Срок действия токена бота истёк');
    $row['scope_list'] = array_values(array_filter(array_map('trim', explode(',', (string)$row['scopes']))));
    return $row;
}

function botTokenCreate(array $in): array
{
    $label = mb_substr(trim((string)($in['label'] ?? '')), 0, 120);
    $kind = (string)($in['kind'] ?? 'generic');
    if (!in_array($kind, BOT_PROVIDERS, true)) $kind = 'generic';
    $scopes = is_array($in['scopes'] ?? null) ? $in['scopes'] : explode(',', (string)($in['scopes'] ?? 'read'));
    $scopes = array_values(array_unique(array_intersect(array_map('trim', $scopes), BOT_SCOPES)));
    if (!$scopes) $scopes = ['read'];
    $days = (int)($in['days'] ?? 0);
    if ($days < 0 || $days > 3650) fail(422, 'days: 0..3650 (0 — без срока)');
    $secret = BOT_TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $id = 'bot-' . bin2hex(random_bytes(6));
    $expires = $days > 0 ? gmdate('Y-m-d H:i:s', time() + $days * 86400) : null;
    q('INSERT INTO bot_tokens (id,label,kind,token_hash,scopes,owner_id,created_at,expires_at) VALUES (?,?,?,?,?,?,?,?)', [
        $id, $label, $kind, hash('sha256', $secret), implode(',', $scopes),
        mb_substr((string)($in['owner'] ?? ''), 0, 32), now(), $expires,
    ]);
    return ['id' => $id, 'label' => $label, 'kind' => $kind, 'scopes' => $scopes, 'token' => $secret, 'expiresAt' => iso($expires)];
}

function botTokenList(): array
{
    $out = [];
    foreach (q('SELECT * FROM bot_tokens ORDER BY created_at DESC, id DESC')->fetchAll() as $r) {
        $out[] = [
            'id' => $r['id'], 'label' => $r['label'], 'kind' => $r['kind'],
            'scopes' => array_values(array_filter(explode(',', (string)$r['scopes']))),
            'createdAt' => iso($r['created_at']), 'expiresAt' => iso($r['expires_at']),
            'revokedAt' => iso($r['revoked_at']), 'lastUsedAt' => iso($r['last_used_at']),
            'active' => $r['revoked_at'] === null && ($r['expires_at'] === null || strtotime((string)$r['expires_at'] . ' UTC') >= time()),
        ];
    }
    return $out;
}

function botTokenRevoke(string $id): array
{
    $row = q('SELECT * FROM bot_tokens WHERE id=?', [$id])->fetch();
    if (!$row) fail(404, 'Токен не найден');
    if ($row['revoked_at'] === null) q('UPDATE bot_tokens SET revoked_at=? WHERE id=?', [now(), $id]);
    return ['ok' => true, 'id' => $id];
}

/** Токен из заголовка Authorization: Bearer (или X-Msl-Token) + лимит на бота. */
function botAuth(): array
{
    $raw = '';
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $h) {
        if (!empty($_SERVER[$h])) {
            $raw = (string)$_SERVER[$h];
            break;
        }
    }
    if ($raw === '' && !empty($_SERVER['HTTP_X_MSL_TOKEN'])) $raw = (string)$_SERVER['HTTP_X_MSL_TOKEN'];
    if (preg_match('/^Bearer\s+(\S+)$/i', $raw, $m)) $raw = $m[1];
    if ($raw === '' || !str_starts_with($raw, BOT_TOKEN_PREFIX)) botFail(401, 'missing_token', 'Нужен заголовок Authorization: Bearer <токен бота>');
    $row = botTokenRow($raw);
    $bucket = bucketTake('bot:' . $row['id'], 300.0, 5.0);
    if ($bucket !== null && $bucket[0] === false) botFail(429, 'rate_limited', 'Слишком много запросов от бота, подождите ' . $bucket[2] . ' с');
    if ($row['last_used_at'] === null || strtotime((string)$row['last_used_at'] . ' UTC') < time() - 60) {
        q('UPDATE bot_tokens SET last_used_at=? WHERE id=?', [now(), $row['id']]);
    }
    return $row;
}

function botScope(array $token, string $scope): void
{
    if (!in_array('*', $token['scope_list'], true) && !in_array($scope, $token['scope_list'], true)) {
        botFail(403, 'scope_denied', 'Токену бота не выдан доступ "' . $scope . '"');
    }
}

/** Разбор "telegram:123456789" в [provider, externalId]. */
function botRef(string $raw): array
{
    if (!preg_match('/^([a-z]{4,8}):([A-Za-z0-9_.:-]{1,64})$/', trim($raw), $m) || !in_array($m[1], BOT_PROVIDERS, true)) {
        botFail(422, 'bad_identity', 'Идентификатор участника ожидается в виде telegram:123456789');
    }
    return [$m[1], $m[2]];
}

function botIdentFromBody(array $b): array
{
    $provider = strtolower(str($b['provider'] ?? '', 16, true));
    if (!in_array($provider, BOT_PROVIDERS, true)) botFail(422, 'bad_identity', 'provider: telegram, discord, vk или generic');
    $ext = str($b['externalId'] ?? '', 64, true);
    if (!preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $ext)) botFail(422, 'bad_identity', 'externalId: 1–64 символа, латиница, цифры, _ . : -');
    return [$provider, $ext, str($b['username'] ?? '', 64)];
}

function botParticipant(bool $required = true): array
{
    $raw = (string)($_SERVER['HTTP_X_MSL_USER'] ?? '');
    if ($raw === '') {
        if ($required) botFail(401, 'not_linked', 'Не указан участник: заголовок X-Msl-User: telegram:123456789');
        return ['provider' => '', 'externalId' => '', 'username' => '', 'link' => null, 'user' => null];
    }
    [$provider, $ext] = botRef($raw);
    $link = q('SELECT * FROM bot_links WHERE provider=? AND external_id=?', [$provider, $ext])->fetch();
    $user = $link ? q('SELECT * FROM users WHERE id=?', [$link['user_id']])->fetch() : false;
    if (!$user && $required) {
        botFail(401, 'not_linked', 'Этот аккаунт мессенджера не привязан к игроку лиги. Пройдите регистрацию или привязку.');
    }
    return [
        'provider' => $provider, 'externalId' => $ext,
        'username' => $link ? (string)$link['username'] : '',
        'link' => $link ?: null, 'user' => $user ?: null,
    ];
}

function botParticipantOut(array $p): array
{
    return ['ref' => $p['provider'] . ':' . $p['externalId'], 'provider' => $p['provider'], 'externalId' => $p['externalId'], 'username' => $p['username']];
}

/** Привязать внешнюю личность к аккаунту. Вызывать внутри txn(), если нужна атомарность с созданием аккаунта. */
function botBind(string $provider, string $externalId, string $username, string $userId, bool $takeover = false): void
{
    $conflict = q('SELECT * FROM bot_links WHERE provider=? AND external_id=? AND user_id<>?', [$provider, $externalId, $userId])->fetch();
    if ($conflict && !$takeover) {
        botFail(409, 'identity_taken', 'Этот аккаунт мессенджера уже привязан к другому игроку лиги');
    }
    if ($conflict) q('DELETE FROM bot_links WHERE id=?', [$conflict['id']]);
    q('DELETE FROM bot_links WHERE provider=? AND user_id=?', [$provider, $userId]);
    q('INSERT INTO bot_links (id,provider,external_id,user_id,username,created_at,updated_at) VALUES (?,?,?,?,?,?,?)', [
        uid('lnk'), $provider, $externalId, $userId, $username, now(), now(),
    ]);
    if ($provider === 'telegram' && preg_match('/^[0-9]{1,18}$/', $externalId)) {
        q('UPDATE users SET tg_chat=NULL WHERE tg_chat=? AND id<>?', [(int)$externalId, $userId]);
        q('UPDATE users SET tg_chat=? WHERE id=?', [(int)$externalId, $userId]);
    }
}

function botUnbind(string $provider, string $externalId, string $userId): bool
{
    $n = q('DELETE FROM bot_links WHERE provider=? AND external_id=? AND user_id=?', [$provider, $externalId, $userId])->rowCount();
    if ($provider === 'telegram' && preg_match('/^[0-9]{1,18}$/', $externalId)) {
        q('UPDATE users SET tg_chat=NULL WHERE id=? AND tg_chat=?', [$userId, (int)$externalId]);
    }
    return $n > 0;
}

function botAccountOut(array $u): array
{
    $o = publicUser($u);
    $o['createdAt'] = iso($u['created_at'] ?? null);
    return $o;
}

function botSettings(): array
{
    $s = docRead()['db']['settings'] ?? [];
    return is_array($s) ? $s : [];
}

function botTournamentList(): array
{
    $d = docRead()['db'];
    $open = (botSettings()['registrationOpen'] ?? true) !== false;
    $out = [];
    foreach ($d['tournaments'] as $t) {
        $out[] = [
            'id' => $t['id'], 'name' => $t['name'], 'short' => $t['short'] ?? '', 'game' => $t['game'] ?? '',
            'status' => $t['status'] ?? '', 'startDate' => $t['startDate'] ?? null, 'endDate' => $t['endDate'] ?? null,
            'format' => $t['format'] ?? '', 'prize' => $t['prize'] ?? '', 'maxTeams' => (int)($t['maxTeams'] ?? 0),
            'registered' => count($t['teams'] ?? []), 'registrationOpen' => $open && ($t['status'] ?? '') !== 'finished',
            'url' => fxSite() . '/#/t/' . rawurlencode((string)$t['id']),
        ];
    }
    return ['tournaments' => $out, 'registrationOpen' => $open, 'registrationUrl' => fxSite() . '/#/register'];
}

function botTeamList(): array
{
    $d = docRead()['db'];
    $tours = [];
    foreach ($d['tournaments'] as $t) foreach ($t['teams'] ?? [] as $id) $tours[$id][] = $t['id'];
    $out = [];
    foreach ($d['teams'] as $t) {
        $out[] = [
            'id' => $t['id'], 'name' => $t['name'], 'tag' => $t['tag'] ?? '', 'orgId' => $t['orgId'] ?? '',
            'tournaments' => array_values($tours[$t['id']] ?? []),
        ];
    }
    return ['teams' => $out];
}

function botMatchList(array $get): array
{
    $d = docRead()['db'];
    $tid = str($get['tournamentId'] ?? '', 64);
    $status = (string)($get['status'] ?? '');
    $plus = max(0, (int)($get['after'] ?? 0));
    $limit = (int)($get['limit'] ?? 50);
    if ($limit < 1 || $limit > 200) $limit = 50;
    $rows = array_values(fxMatches($d, $tid !== '' ? $tid : null));
    if (in_array($status, ['scheduled', 'live', 'finished'], true)) {
        $rows = array_filter($rows, fn($m) => ($m['status'] ?? 'scheduled') === $status);
    }
    $from = $plus > 0 ? $plus : time() - 7 * 86400;
    $rows = array_filter($rows, fn($m) => ($m['ts'] ?? 0) >= $from);
    usort($rows, fn($a, $b) => ($a['ts'] ?? PHP_INT_MAX) <=> ($b['ts'] ?? PHP_INT_MAX));
    $out = [];
    foreach (array_slice($rows, 0, $limit) as $m) {
        $rec = $m['rec'] ?? [];
        $out[] = [
            'id' => $m['mid'], 'tournamentId' => $m['tid'], 'stage' => $m['stage'],
            'title' => fxTitle($d, $m), 'teamA' => ['id' => $m['a'], 'name' => fxName($d, $m['a'])],
            'teamB' => ['id' => $m['b'], 'name' => fxName($d, $m['b'])], 'bo' => (int)($m['bo'] ?? 1),
            'status' => $m['status'] ?? 'scheduled',
            'score' => ['a' => isset($rec['scoreA']) ? (int)$rec['scoreA'] : null, 'b' => isset($rec['scoreB']) ? (int)$rec['scoreB'] : null],
            'startAt' => isset($m['ts']) && $m['ts'] ? gmdate('c', (int)$m['ts']) : null,
            'url' => fxLink($m),
        ];
    }
    return ['matches' => $out];
}

function botMe(array $p): array
{
    $u = $p['user'];
    $d = docRead()['db'];
    $teams = [];
    foreach ($d['teams'] as $t) {
        if (!canManageTeam($d, $t, $u['id'])) continue;
        $in = [];
        foreach ($d['tournaments'] as $tr) if (in_array($t['id'], $tr['teams'] ?? [], true)) $in[] = $tr['id'];
        $teams[] = ['id' => $t['id'], 'name' => $t['name'], 'tag' => $t['tag'] ?? '', 'tournaments' => $in];
    }
    $apps = array_map('appOut', q('SELECT * FROM applications WHERE user_id=? ORDER BY created_at DESC, id DESC LIMIT 50', [$u['id']])->fetchAll());
    return [
        'user' => botAccountOut($u), 'participant' => botParticipantOut($p), 'teams' => $teams, 'applications' => $apps,
        'registrationOpen' => (botSettings()['registrationOpen'] ?? true) !== false,
    ];
}

function botApply(array $token, array $p): never
{
    botScope($token, 'apply');
    $b = body();
    $u = $p['user'];
    $set = botSettings();
    if (($set['registrationOpen'] ?? true) === false) botFail(403, 'registration_closed', 'Приём заявок сейчас закрыт');
    if (trim((string)($b['contact'] ?? '')) === '') {
        $b['contact'] = $p['username'] !== '' ? '@' . ltrim($p['username'], '@') : (string)$u['login'];
    }
    $discord = str($b['discord'] ?? '', 64);
    if ($discord !== '') {
        q('UPDATE users SET discord=? WHERE id=?', [$discord, $u['id']]);
        $u['discord'] = $discord;
    }
    if (trim((string)$u['discord']) === '') {
        botFail(422, 'discord_required', 'Укажите Discord: поле discord в заявке или профиль на сайте');
    }
    $id = insertApplication($b, $u['id']);
    $res = ['ok' => true, 'id' => $id, 'status' => 'pending'];
    if (($set['autoApprove'] ?? true) !== false) {
        try {
            $createdId = applyApplication(appOut(q('SELECT * FROM applications WHERE id=?', [$id])->fetch()), true);
            if (($b['kind'] ?? '') === 'organization') $res['orgId'] = $createdId;
            elseif (($b['kind'] ?? '') === 'team') $res['teamId'] = $createdId;
        } catch (Throwable $e) {
            q('DELETE FROM applications WHERE id=?', [$id]);
            throw $e;
        }
        q("UPDATE applications SET status='approved', decided_at=?, note='авто' WHERE id=?", [now(), $id]);
        $res['auto'] = true;
        $res['status'] = 'approved';
    }
    fxAppNotify($id, !empty($res['auto']));
    ok($res);
}

/** Маршруты Bot API v1. */
function botRoute(string $method, string $route): never
{
    if (!preg_match('#^bot/v1/(.*)$#', $route, $m)) fail(404, 'unknown route');
    $path = trim($m[1], '/');
    $token = botAuth();

    switch ("$method $path") {
        case 'GET ping':
            botScope($token, 'read');
            ok([
                'ok' => true, 'api' => 'msl-bot', 'version' => BOT_API_VERSION, 'serverTime' => gmdate('c'),
                'site' => fxSite(), 'token' => ['id' => $token['id'], 'kind' => $token['kind'], 'scopes' => $token['scope_list']],
                'providers' => BOT_PROVIDERS,
            ]);

        case 'GET tournaments':
            botScope($token, 'read');
            ok(botTournamentList());

        case 'GET teams':
            botScope($token, 'read');
            ok(botTeamList());

        case 'GET matches':
            botScope($token, 'read');
            ok(botMatchList($_GET));

        case 'POST accounts/register':
            botScope($token, 'register');
            $b = body();
            [$provider, $ext, $username] = botIdentFromBody($b);
            if (q('SELECT 1 FROM bot_links WHERE provider=? AND external_id=?', [$provider, $ext])->fetch()) {
                botFail(409, 'already_linked', 'Этот аккаунт мессенджера уже привязан. Используйте accounts/link.');
            }
            $login = strtolower(str($b['login'] ?? '', 24, true));
            if (!preg_match('/^[a-z0-9_.-]{3,24}$/', $login)) botFail(422, 'bad_login', 'Логин: 3–24 символа, латиница, цифры, _ . -');
            $pw = (string)($b['password'] ?? '');
            if (mb_strlen($pw) < 8 || mb_strlen($pw) > 128) botFail(422, 'bad_password', 'Пароль: от 8 до 128 символов');
            if ((int)q('SELECT COUNT(*) FROM users')->fetchColumn() > 5000) botFail(503, 'registration_closed', 'Регистрация временно закрыта');
            $id = uid('u');
            $name = str($b['name'] ?? '', 60) !== '' ? str($b['name'], 60) : $username;
            $discord = str($b['discord'] ?? '', 64);
            txn(function () use ($id, $login, $pw, $name, $discord, $provider, $ext, $username, $b) {
                try {
                    q('INSERT INTO users (id, login, pass_hash, name, discord, created_at) VALUES (?,?,?,?,?,?)', [$id, $login, password_hash($pw, PASSWORD_DEFAULT), $name, $discord, now()]);
                } catch (PDOException $e) {
                    if ((string)$e->getCode() === '23000') botFail(409, 'login_taken', 'Логин занят');
                    throw $e;
                }
                botBind($provider, $ext, $username, $id, !empty($b['takeover']));
            });
            $u = q('SELECT * FROM users WHERE id=?', [$id])->fetch();
            ok(['ok' => true, 'user' => botAccountOut($u), 'participant' => botParticipantOut(['provider' => $provider, 'externalId' => $ext, 'username' => $username])]);

        case 'POST accounts/link':
            botScope($token, 'register');
            $b = body();
            [$provider, $ext, $username] = botIdentFromBody($b);
            $code = str($b['code'] ?? '', 64);
            if ($code !== '') {
                if ($provider !== 'telegram') botFail(422, 'bad_code', 'Код привязки выдаётся только для Telegram');
                $uid = q('SELECT v FROM kv WHERE k=? AND exp>?', ["tglink:$code", time()])->fetchColumn();
                q('DELETE FROM kv WHERE k=?', ["tglink:$code"]);
                if ($uid === false) botFail(410, 'code_expired', 'Код привязки не найден или истёк, получите новый на сайте');
                $u = q('SELECT * FROM users WHERE id=?', [(string)$uid])->fetch();
            } else {
                $u = q('SELECT * FROM users WHERE login=?', [strtolower(str($b['login'] ?? '', 24))])->fetch();
                $okpw = password_verify((string)($b['password'] ?? ''), $u['pass_hash'] ?? password_hash('dummy', PASSWORD_DEFAULT));
                if (!$u || !$okpw) botFail(401, 'bad_credentials', 'Неверный логин или пароль');
            }
            if (!$u) botFail(404, 'not_found', 'Аккаунт не найден');
            if (!empty($u['banned'])) botFail(403, 'banned', 'Аккаунт заблокирован организатором');
            txn(fn() => botBind($provider, $ext, $username, (string)$u['id'], !empty($b['takeover'])));
            ok(['ok' => true, 'user' => botAccountOut(q('SELECT * FROM users WHERE id=?', [$u['id']])->fetch()), 'participant' => botParticipantOut(['provider' => $provider, 'externalId' => $ext, 'username' => $username])]);

        case 'POST accounts/unlink':
            botScope($token, 'register');
            $p = botParticipant();
            $gone = botUnbind($p['provider'], $p['externalId'], (string)$p['user']['id']);
            if (!$gone) botFail(404, 'not_linked', 'Привязка не найдена');
            ok(['ok' => true]);

        case 'GET me':
            botScope($token, 'read');
            ok(botMe(botParticipant()));

        case 'POST applications':
            botApply($token, botParticipant());

        case 'GET applications':
            botScope($token, 'read');
            $p = botParticipant();
            $rows = q('SELECT * FROM applications WHERE user_id=? ORDER BY created_at DESC, id DESC LIMIT 50', [$p['user']['id']])->fetchAll();
            ok(['applications' => array_map('appOut', $rows)]);

        case 'GET application':
            botScope($token, 'read');
            $p = botParticipant();
            $a = q('SELECT * FROM applications WHERE id=? AND user_id=?', [str($_GET['id'] ?? '', 64), $p['user']['id']])->fetch();
            if (!$a) botFail(404, 'not_found', 'Заявка не найдена');
            ok(['application' => appOut($a)]);
    }
    botFail(404, 'unknown_route', 'Неизвестный маршрут Bot API');
}

/** CLI: php api/index.php bot-token-create|bot-token-list|bot-token-revoke */
function botCli(array $argv): bool
{
    $cmd = $argv[1] ?? '';
    if (!in_array($cmd, ['bot-token-create', 'bot-token-list', 'bot-token-revoke'], true)) return false;
    $opts = [];
    foreach (array_slice($argv, 2) as $a) {
        if (preg_match('/^--([a-z-]+)=(.*)$/', (string)$a, $m)) $opts[$m[1]] = $m[2];
    }
    try {
        switch ($cmd) {
            case 'bot-token-create':
                $r = botTokenCreate($opts);
                echo "Токен бота (показывается один раз, сохраните):\n{$r['token']}\n";
                echo "id: {$r['id']}\nscopes: " . implode(',', $r['scopes']) . "\n";
                echo 'expiresAt: ' . ($r['expiresAt'] ?? 'без срока') . "\n";
                break;
            case 'bot-token-list':
                foreach (botTokenList() as $t) {
                    printf("%-16s %-10s %-12s %-22s %s\n", $t['id'], $t['kind'], implode(',', $t['scopes']), $t['label'], $t['active'] ? 'active' : 'inactive');
                }
                break;
            case 'bot-token-revoke':
                $r = botTokenRevoke((string)($opts['id'] ?? ''));
                echo "revoked: {$r['id']}\n";
                break;
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'bot api: ' . $e->getMessage() . "\n");
        exit(1);
    }
    return true;
}
