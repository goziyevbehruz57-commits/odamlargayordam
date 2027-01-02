<?php
declare(strict_types=1);

/*
 * Majburiy obuna + guruh ogohlantirish boti
 * PHP 8.1+, cURL, PDO SQLite talab qilinadi.
 *
 * O'RNATISH:
 * 1) Hosting Environment Variables: BOT_TOKEN, ADMIN_ID, WEBHOOK_SECRET.
 * 2) Faylni HTTPS ishlaydigan PHP 8.1+ hostingga index.php nomi bilan joylang.
 * 3) Hostingda doimiy yoziladigan disk bo'lsin (bot.sqlite yaratiladi).
 * 4) BotFather -> /setprivacy -> Disable.
 * 5) Kanal/guruhlarni tekshirish uchun botni har bir majburiy chatga
 *    administrator qilib qo'shing. Guruhni kuzatish uchun admin shart emas.
 * 6) Webhook o'rnating:
 *    https://api.telegram.org/bot<TOKEN>/setWebhook?url=https://SAYT/index.php&secret_token=SECRET
 *    WEBHOOK_SECRET ni shu SECRET bilan bir xil qiling.
 *
 * Eslatma: bot guruhda admin bo'lmasa, foydalanuvchi xabarini o'chira olmaydi
 * yoki yozish huquqini cheklay olmaydi. Bot xabarni o'chirgandek ko'rsatmaydi;
 * foydalanuvchiga alohida, aniq ogohlantirish yuboradi.
 */

// Maxfiy sozlamalar faqat hosting environment variables orqali olinadi.
define('BOT_TOKEN', (string)(getenv('BOT_TOKEN') ?: ''));
define('OWNER_ID', (int)(getenv('OWNER_ID') ?: '9046532648'));
define('WEBHOOK_SECRET', (string)(getenv('WEBHOOK_SECRET') ?: ''));
define('DB_FILE', (string)(getenv('DB_FILE') ?: (__DIR__ . '/bot.sqlite')));
const COOLDOWN_SECONDS = 1800;
const MAX_POSTS = 4;

if (BOT_TOKEN === '' || OWNER_ID <= 0 || WEBHOOK_SECRET === '') {
    http_response_code(503);
    exit('Bot sozlanmagan: BOT_TOKEN, OWNER_ID va WEBHOOK_SECRET talab qilinadi.');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO('sqlite:' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('PRAGMA busy_timeout=5000');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS required_chats (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            chat_id TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            link TEXT NOT NULL,
            kind TEXT NOT NULL DEFAULT 'channel',
            created_at INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS user_state (
            user_id INTEGER PRIMARY KEY,
            state TEXT NOT NULL,
            payload TEXT NOT NULL DEFAULT '',
            updated_at INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS cooldowns (
            chat_id TEXT NOT NULL,
            user_id INTEGER NOT NULL,
            sent_at INTEGER NOT NULL,
            PRIMARY KEY(chat_id, user_id)
        );
        CREATE TABLE IF NOT EXISTS stats (
            key TEXT PRIMARY KEY,
            value INTEGER NOT NULL DEFAULT 0
        );
    ");
    for ($i = 1; $i <= MAX_POSTS; $i++) {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings(key,value) VALUES(?,?)');
        $stmt->execute(["post{$i}", defaultPost($i)]);
    }
    $pdo->exec("INSERT OR IGNORE INTO settings(key,value) VALUES('ad','')");
    return $pdo;
}

function defaultPost(int $n): string {
    $defaults = [
        1 => "📢 Guruhda qatnashishdan oldin quyidagi majburiy kanallarga obuna bo‘ling.",
        2 => "ℹ️ Obuna bo‘lish orqali yangiliklar va foydali e’lonlardan xabardor bo‘lasiz.",
        3 => "👇 Kerakli kanal yoki guruhni tanlang va obuna bo‘lganingizdan so‘ng tekshiring.",
        4 => "✅ Obuna holatini pastdagi tugma orqali qayta tekshirishingiz mumkin."
    ];
    return $defaults[$n] ?? '';
}

function setting(string $key, string $default = ''): string {
    $s = db()->prepare('SELECT value FROM settings WHERE key=?');
    $s->execute([$key]);
    $v = $s->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function setSetting(string $key, string $value): void {
    $s = db()->prepare('INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
    $s->execute([$key, $value]);
}

function tg(string $method, array $params = []): array {
    if (BOT_TOKEN === '') {
        return ['ok' => false, 'description' => 'BOT_TOKEN sozlanmagan'];
    }
    $url = 'https://api.telegram.org/bot' . BOT_TOKEN . '/' . $method;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['ok' => false, 'description' => $err ?: 'Network error'];
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Telegram javobi JSON emas'];
}

function sendText(int|string $chatId, string $text, ?array $keyboard = null, string $parseMode = 'HTML'): array {
    $params = [
        'chat_id' => $chatId,
        'text' => $text,
        'parse_mode' => $parseMode,
        'disable_web_page_preview' => true
    ];
    if ($keyboard !== null) $params['reply_markup'] = json_encode($keyboard, JSON_UNESCAPED_UNICODE);
    return tg('sendMessage', $params);
}

function answerCb(string $id, string $text = '', bool $alert = false): void {
    tg('answerCallbackQuery', [
        'callback_query_id' => $id,
        'text' => $text,
        'show_alert' => $alert
    ]);
}

function isOwner(int $id): bool {
    return $id === (int)OWNER_ID;
}

function html(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mainKeyboard(): array {
    return ['inline_keyboard' => [
        [['text' => '📢 Majburiy kanallar/guruhlar', 'callback_data' => 'admin:chats']],
        [['text' => '📝 Postlarni sozlash', 'callback_data' => 'admin:posts'],
         ['text' => '📣 Reklama', 'callback_data' => 'admin:ad']],
        [['text' => '📊 Statistika', 'callback_data' => 'admin:stats'],
         ['text' => 'ℹ️ Yordam', 'callback_data' => 'admin:help']]
    ]];
}

function showAdmin(int $chat): void {
    sendText($chat,
        "⚙️ <b>BOT BOSHQARUV PANELI</b>\n\n" .
        "Barcha sozlamalarni shu yerdan boshqarishingiz mumkin.\n" .
        "Majburiy chatlar, 4 ta e’lon posti va reklama matni kodni o‘zgartirmasdan yangilanadi.",
        mainKeyboard()
    );
}

function requiredChats(): array {
    return db()->query('SELECT * FROM required_chats ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
}

function chatsKeyboard(): array {
    $rows = [
        [['text' => '➕ Kanal/guruh qo‘shish', 'callback_data' => 'admin:addchat']],
        [['text' => '📋 Ro‘yxatni ko‘rish', 'callback_data' => 'admin:listchats']],
        [['text' => '⬅️ Asosiy panel', 'callback_data' => 'admin:home']]
    ];
    return ['inline_keyboard' => $rows];
}

function showChats(int $chat): void {
    $items = requiredChats();
    $txt = "📢 <b>MAJBURIY OBUNA CHATLARI</b>\n\n";
    if (!$items) $txt .= "Hozircha chat qo‘shilmagan.\n";
    foreach ($items as $item) {
        $txt .= "• " . html($item['title']) . " (" . html($item['kind']) . ")\n";
        $txt .= "  ID: <code>" . html($item['chat_id']) . "</code>\n";
    }
    sendText($chat, $txt, chatsKeyboard());
}

function listChatsWithDelete(int $chat): void {
    $items = requiredChats();
    $rows = [];
    foreach ($items as $item) {
        $rows[] = [[
            'text' => '🗑 ' . mb_substr($item['title'], 0, 45),
            'callback_data' => 'admin:delchat:' . $item['id']
        ]];
    }
    $rows[] = [['text' => '⬅️ Orqaga', 'callback_data' => 'admin:chats']];
    sendText($chat, "O‘chirish uchun chatni tanlang:", ['inline_keyboard' => $rows]);
}

function setState(int $userId, string $state, string $payload = ''): void {
    $s = db()->prepare('INSERT INTO user_state(user_id,state,payload,updated_at) VALUES(?,?,?,?) ON CONFLICT(user_id) DO UPDATE SET state=excluded.state,payload=excluded.payload,updated_at=excluded.updated_at');
    $s->execute([$userId, $state, $payload, time()]);
}

function getState(int $userId): ?array {
    $s = db()->prepare('SELECT state,payload FROM user_state WHERE user_id=?');
    $s->execute([$userId]);
    $r = $s->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function clearState(int $userId): void {
    $s = db()->prepare('DELETE FROM user_state WHERE user_id=?');
    $s->execute([$userId]);
}

function getChatMemberStatus(string $chatId, int $userId): ?string {
    $r = tg('getChatMember', ['chat_id' => $chatId, 'user_id' => $userId]);
    if (empty($r['ok'])) return null;
    return (string)($r['result']['status'] ?? '');
}

function userIsMember(string $chatId, int $userId): bool {
    $r = tg('getChatMember', ['chat_id' => $chatId, 'user_id' => $userId]);
    if (empty($r['ok'])) return false;
    $m = $r['result'] ?? [];
    $status = $m['status'] ?? 'left';
    if (in_array($status, ['creator', 'administrator', 'member'], true)) return true;
    if ($status === 'restricted') return !empty($m['is_member']);
    return false;
}

function checkAllSubscriptions(int $userId): array {
    $missing = [];
    foreach (requiredChats() as $item) {
        if (!userIsMember((string)$item['chat_id'], $userId)) $missing[] = $item;
    }
    return $missing;
}

function joinKeyboard(array $missing): array {
    $rows = [];
    foreach ($missing as $item) {
        $rows[] = [[
            'text' => '📢 ' . mb_substr($item['title'], 0, 55),
            'url' => $item['link']
        ]];
    }
    $rows[] = [['text' => '✅ Obunani tekshirish', 'callback_data' => 'sub:check']];
    return ['inline_keyboard' => $rows];
}

function mentionUser(array $from): string {
    $id = (int)($from['id'] ?? 0);
    $name = (string)($from['first_name'] ?? 'Foydalanuvchi');
    return '<a href="tg://user?id=' . $id . '">' . html($name) . '</a>';
}

function cooldownAllows(string $chatId, int $userId): bool {
    $s = db()->prepare('SELECT sent_at FROM cooldowns WHERE chat_id=? AND user_id=?');
    $s->execute([$chatId, $userId]);
    $last = $s->fetchColumn();
    if ($last !== false && time() - (int)$last < COOLDOWN_SECONDS) return false;
    $u = db()->prepare('INSERT INTO cooldowns(chat_id,user_id,sent_at) VALUES(?,?,?) ON CONFLICT(chat_id,user_id) DO UPDATE SET sent_at=excluded.sent_at');
    $u->execute([$chatId, $userId, time()]);
    return true;
}

function incrementStat(string $key): void {
    $s = db()->prepare('INSERT INTO stats(key,value) VALUES(?,1) ON CONFLICT(key) DO UPDATE SET value=value+1');
    $s->execute([$key]);
}

function sendSubscriptionPrompt(array $message, array $missing): void {
    $chatId = $message['chat']['id'];
    $from = $message['from'] ?? [];
    $mention = mentionUser($from);
    $text = "⚠️ <b>MAJBURIY OBUNA</b>\n\n";
    $text .= "👤 " . $mention . "\n\n";
    $text .= "Siz quyidagi majburiy kanal yoki guruhlarning barchasiga obuna bo‘lmagansiz.\n";
    $text .= "Iltimos, obuna bo‘ling va «Obunani tekshirish» tugmasini bosing.";
    sendText($chatId, $text, joinKeyboard($missing));
    incrementStat('warnings');
}

function adminStatsText(): string {
    $chats = (int)db()->query('SELECT COUNT(*) FROM required_chats')->fetchColumn();
    $warnings = (int)(db()->query("SELECT value FROM stats WHERE key='warnings'")->fetchColumn() ?: 0);
    $members = (int)(db()->query("SELECT value FROM stats WHERE key='messages_seen'")->fetchColumn() ?: 0);
    return "📊 <b>STATISTIKA</b>\n\nMajburiy chatlar: <b>{$chats}</b>\nKuzatilgan xabarlar: <b>{$members}</b>\nYuborilgan ogohlantirishlar: <b>{$warnings}</b>";
}

function handleAdminText(int $chatId, int $userId, string $text): bool {
    $state = getState($userId);
    if (!$state) return false;

    if ($text === '/cancel') {
        clearState($userId);
        sendText($chatId, 'Bekor qilindi.', mainKeyboard());
        return true;
    }

    if ($state['state'] === 'add_chat') {
        // Format: @username yoki -100... | https://t.me/... | Nomi | channel/group
        $parts = array_map('trim', explode('|', $text));
        if (count($parts) < 3) {
            sendText($chatId, "Format noto‘g‘ri.\n\n<code>@kanal | https://t.me/kanal | Kanal nomi</code>\n\nGuruh uchun ham xuddi shunday. Bekor qilish: /cancel");
            return true;
        }
        $chatRef = $parts[0];
        $link = $parts[1];
        $title = $parts[2];
        $kind = strtolower($parts[3] ?? 'channel');
        if (!preg_match('~^https://t\.me/(?!joinchat/)[A-Za-z0-9_+/?-]+$~', $link) &&
            !preg_match('~^https://t\.me/\+[A-Za-z0-9_-]+$~', $link)) {
            sendText($chatId, 'Havola https://t.me/... ko‘rinishida bo‘lishi kerak. Qayta yuboring yoki /cancel.');
            return true;
        }
        if (!in_array($kind, ['channel', 'group'], true)) $kind = 'channel';

        $info = tg('getChat', ['chat_id' => $chatRef]);
        if (empty($info['ok'])) {
            sendText($chatId, "Chat topilmadi. Bot o‘sha kanal/guruhga qo‘shilganini va ID/@username to‘g‘riligini tekshiring.\nTelegram javobi: " . html((string)($info['description'] ?? 'xato')));
            return true;
        }
        $realId = (string)$info['result']['id'];
        $realTitle = (string)($info['result']['title'] ?? $title);
        $botIdInfo = tg('getMe');
        $botId = (int)($botIdInfo['result']['id'] ?? 0);
        $status = $botId ? getChatMemberStatus($realId, $botId) : null;
        if (!in_array($status, ['administrator', 'creator'], true)) {
            sendText($chatId, "⚠️ Bot bu chatda administrator emas.\nObunani ishonchli tekshirish uchun botni shu kanal/guruhga administrator qilib qo‘shing. Keyin shu ma’lumotni qayta yuboring.");
            return true;
        }
        try {
            $s = db()->prepare('INSERT INTO required_chats(chat_id,title,link,kind,created_at) VALUES(?,?,?,?,?)');
            $s->execute([$realId, $title !== '' ? $title : $realTitle, $link, $kind, time()]);
            clearState($userId);
            sendText($chatId, "✅ <b>Majburiy chat qo‘shildi!</b>\n\n" . html($realTitle) . "\nID: <code>{$realId}</code>", mainKeyboard());
        } catch (Throwable $e) {
            sendText($chatId, 'Bu chat avval qo‘shilgan bo‘lishi mumkin. Boshqa chat yuboring yoki /cancel.');
        }
        return true;
    }

    if ($state['state'] === 'edit_post') {
        $n = (int)$state['payload'];
        if ($n < 1 || $n > MAX_POSTS) {
            clearState($userId);
            sendText($chatId, 'Noto‘g‘ri post raqami.');
            return true;
        }
        setSetting("post{$n}", $text);
        clearState($userId);
        sendText($chatId, "✅ {$n}-post saqlandi.", postsKeyboard());
        return true;
    }

    if ($state['state'] === 'edit_ad') {
        setSetting('ad', $text === '/clear' ? '' : $text);
        clearState($userId);
        sendText($chatId, $text === '/clear' ? 'Reklama o‘chirildi.' : '✅ Reklama saqlandi.', mainKeyboard());
        return true;
    }
    return false;
}

function postsKeyboard(): array {
    $rows = [];
    for ($i = 1; $i <= MAX_POSTS; $i++) {
        $rows[] = [['text' => "✏️ {$i}-postni o‘zgartirish", 'callback_data' => "admin:post:{$i}"]];
    }
    $rows[] = [['text' => '⬅️ Asosiy panel', 'callback_data' => 'admin:home']];
    return ['inline_keyboard' => $rows];
}

function handleCallback(array $cb): void {
    $id = (string)$cb['id'];
    $fromId = (int)$cb['from']['id'];
    $data = (string)($cb['data'] ?? '');
    $chatId = (int)($cb['message']['chat']['id'] ?? $fromId);

    if (str_starts_with($data, 'sub:')) {
        if ($data === 'sub:check') {
            $missing = checkAllSubscriptions($fromId);
            if (!$missing) {
                answerCb($id, '✅ Obuna tasdiqlandi!');
                sendText($chatId, "✅ " . mentionUser($cb['from']) . ", obunangiz tasdiqlandi. Rahmat!", null);
            } else {
                answerCb($id, 'Hali barcha chatlarga obuna bo‘lmagansiz.', true);
            }
        }
        return;
    }

    if (!isOwner($fromId)) {
        answerCb($id, 'Bu bo‘lim faqat bot egasi uchun.', true);
        return;
    }
    answerCb($id);

    if ($data === 'admin:home') showAdmin($chatId);
    elseif ($data === 'admin:chats') showChats($chatId);
    elseif ($data === 'admin:addchat') {
        setState($fromId, 'add_chat');
        sendText($chatId,
            "➕ <b>Majburiy kanal/guruh qo‘shish</b>\n\n" .
            "Avval botni kerakli kanal yoki guruhga administrator qilib qo‘shing.\n" .
            "So‘ng quyidagi formatda yuboring:\n\n" .
            "<code>@username | https://t.me/username | Ko‘rinadigan nom | channel</code>\n\n" .
            "Guruh uchun oxirgi qiymatni <code>group</code> qiling. Ommaviy chatda @username, yopiq chatda -100... ID ishlating va taklif havolasini kiriting.\n\nBekor qilish: /cancel"
        );
    } elseif ($data === 'admin:listchats') listChatsWithDelete($chatId);
    elseif (preg_match('/^admin:delchat:(\d+)$/', $data, $m)) {
        $s = db()->prepare('DELETE FROM required_chats WHERE id=?');
        $s->execute([(int)$m[1]]);
        sendText($chatId, '🗑 Majburiy chat ro‘yxatdan o‘chirildi.', chatsKeyboard());
    } elseif ($data === 'admin:posts') {
        $txt = "📝 <b>POSTLARNI SOZLASH</b>\n\n";
        for ($i = 1; $i <= MAX_POSTS; $i++) {
            $txt .= "<b>{$i}-post:</b>\n" . html(setting("post{$i}")) . "\n\n";
        }
        sendText($chatId, $txt, postsKeyboard());
    } elseif (preg_match('/^admin:post:([1-4])$/', $data, $m)) {
        $n = (int)$m[1];
        setState($fromId, 'edit_post', (string)$n);
        sendText($chatId, "{$n}-post uchun yangi matnni yuboring. Bekor qilish: /cancel");
    } elseif ($data === 'admin:ad') {
        setState($fromId, 'edit_ad');
        $current = setting('ad');
        sendText($chatId, "📣 <b>REKLAMA MATNI</b>\n\nHozirgi reklama:\n" . ($current !== '' ? html($current) : 'Reklama kiritilmagan.') . "\n\nYangi reklama matnini yuboring. O‘chirish uchun /clear, bekor qilish uchun /cancel.");
    } elseif ($data === 'admin:stats') {
        sendText($chatId, adminStatsText(), mainKeyboard());
    } elseif ($data === 'admin:help') {
        sendText($chatId,
            "ℹ️ <b>YORDAM</b>\n\n" .
            "• Bot guruhdagi yangi xabarlarni ko‘rishi uchun BotFather’da Privacy Mode = Disable bo‘lishi kerak.\n" .
            "• Bot kuzatiladigan guruhda oddiy a’zo bo‘lishi mumkin.\n" .
            "• Har bir majburiy kanal/guruhda bot administrator bo‘lishi shart: aks holda getChatMember tekshiruvi ishonchli ishlamaydi.\n" .
            "• Admin bo‘lmagan bot foydalanuvchi xabarini o‘chira olmaydi va yozish huquqini cheklay olmaydi.\n" .
            "• Bot faqat yangi kelgan xabarlarni ko‘radi, oldingi xabarlar tarixini o‘qimaydi.\n" .
            "• E’lonlar foydalanuvchining xabari o‘chirilganini bildirmaydi; bot alohida ogohlantirish yuboradi.",
            mainKeyboard()
        );
    }
}

function handleGroupMessage(array $message): void {
    $chat = $message['chat'] ?? [];
    $from = $message['from'] ?? [];
    if (!isset($chat['id'], $from['id'])) return;
    if (!empty($from['is_bot'])) return;
    if (($chat['type'] ?? '') === 'private') return;

    $chatId = (string)$chat['id'];
    $userId = (int)$from['id'];
    incrementStat('messages_seen');

    // Matn bo'lmagan xabarlar ham foydalanuvchi faolligi sifatida tekshiriladi.
    $missing = checkAllSubscriptions($userId);
    if (!$missing) return;
    if (!cooldownAllows($chatId, $userId)) return;

    // Sozlangan 1-4 postlar ketma-ket yuboriladi.
    for ($i = 1; $i <= MAX_POSTS; $i++) {
        $post = trim(setting("post{$i}"));
        if ($post !== '') {
            sendText($chatId, html($post));
        }
    }
    $ad = trim(setting('ad'));
    if ($ad !== '') sendText($chatId, html($ad));

    sendSubscriptionPrompt($message, $missing);
}

function runBot(): void {
    if (WEBHOOK_SECRET === '') {
        http_response_code(503);
        echo 'Webhook secret sozlanmagan';
        return;
    }
    if (isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'])) {
        $received = (string)$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'];
        if (!hash_equals(WEBHOOK_SECRET, $received)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
    } elseif (WEBHOOK_SECRET !== '') {
        // Secret sozlangan bo'lsa, webhook headeri kelishi shart.
        http_response_code(403);
        echo 'Forbidden';
        return;
    }

    $raw = file_get_contents('php://input');
    $update = json_decode($raw ?: '', true);
    if (!is_array($update)) {
        echo 'Bot is ready';
        return;
    }

    try {
        if (isset($update['callback_query'])) {
            handleCallback($update['callback_query']);
        } elseif (isset($update['message'])) {
            $message = $update['message'];
            $chatId = (int)($message['chat']['id'] ?? 0);
            $userId = (int)($message['from']['id'] ?? 0);
            $text = trim((string)($message['text'] ?? ''));

            if (($message['chat']['type'] ?? '') === 'private' && $userId > 0 && isOwner($userId)) {
                if ($text === '/start' || $text === '/admin') {
                    clearState($userId);
                    showAdmin($chatId);
                } elseif (handleAdminText($chatId, $userId, $text)) {
                    // State bo'yicha boshqaruv xabari qayta ishlangan.
                } else {
                    sendText($chatId, "Admin panelni ochish: /admin\nBekor qilish: /cancel", mainKeyboard());
                }
            } else {
                handleGroupMessage($message);
            }
        }
    } catch (Throwable $e) {
        // Xatoni foydalanuvchiga maxfiy server ma'lumotlari bilan chiqarmaymiz.
        error_log('Telegram bot error: ' . $e->getMessage());
    }
    echo 'OK';
}

runBot();