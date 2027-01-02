const MAX_POSTS = 4;
const COOLDOWN_SECONDS = 1800;

const DEFAULT_POSTS = [
  "📢 Guruhda qatnashishdan oldin quyidagi majburiy kanallarga obuna bo‘ling.",
  "ℹ️ Obuna bo‘lish orqali yangiliklar va foydali e’lonlardan xabardor bo‘lasiz.",
  "👇 Kerakli kanal yoki guruhni tanlang va obuna bo‘lganingizdan so‘ng tekshiring.",
  "✅ Obuna holatini pastdagi tugma orqali qayta tekshirishingiz mumkin."
];

const html = (value = "") => String(value).replace(/[&<>"']/g, c => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
}[c]));

async function query(env, sql, ...values) {
  return env.DB.prepare(sql).bind(...values).run();
}
async function first(env, sql, ...values) {
  return env.DB.prepare(sql).bind(...values).first();
}
async function all(env, sql, ...values) {
  const result = await env.DB.prepare(sql).bind(...values).all();
  return result.results || [];
}
async function setting(env, key, fallback = "") {
  const row = await first(env, "SELECT value FROM settings WHERE key = ?", key);
  return row ? row.value : fallback;
}
async function setSetting(env, key, value) {
  await query(env, "INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value", key, value);
}
async function tg(env, method, params = {}) {
  const response = await fetch(`https://api.telegram.org/bot${env.BOT_TOKEN}/${method}`, {
    method: "POST",
    headers: { "content-type": "application/json" },
    body: JSON.stringify(params)
  });
  return await response.json();
}
async function sendText(env, chatId, text, keyboard = null) {
  const params = { chat_id: chatId, text, parse_mode: "HTML", disable_web_page_preview: true };
  if (keyboard) params.reply_markup = keyboard;
  return tg(env, "sendMessage", params);
}
async function answerCb(env, id, text = "", alert = false) {
  return tg(env, "answerCallbackQuery", { callback_query_id: id, text, show_alert: alert });
}
const isOwner = (env, id) => Number(id) === Number(env.OWNER_ID);

async function ensureDefaults(env) {
  for (let i = 1; i <= MAX_POSTS; i++) {
    await query(env, "INSERT OR IGNORE INTO settings(key,value) VALUES(?,?)", `post${i}`, DEFAULT_POSTS[i - 1]);
  }
  await query(env, "INSERT OR IGNORE INTO settings(key,value) VALUES('ad','')");
}
const mainKeyboard = () => ({ inline_keyboard: [
  [{ text: "📢 Majburiy kanallar/guruhlar", callback_data: "admin:chats" }],
  [{ text: "📝 Postlarni sozlash", callback_data: "admin:posts" }, { text: "📣 Reklama", callback_data: "admin:ad" }],
  [{ text: "📊 Statistika", callback_data: "admin:stats" }, { text: "ℹ️ Yordam", callback_data: "admin:help" }]
]});
const chatsKeyboard = () => ({ inline_keyboard: [
  [{ text: "➕ Kanal/guruh qo‘shish", callback_data: "admin:addchat" }],
  [{ text: "📋 Ro‘yxatni ko‘rish", callback_data: "admin:listchats" }],
  [{ text: "⬅️ Asosiy panel", callback_data: "admin:home" }]
]});
const postsKeyboard = () => ({ inline_keyboard: [
  ...Array.from({ length: MAX_POSTS }, (_, i) => [{ text: `✏️ ${i + 1}-postni o‘zgartirish`, callback_data: `admin:post:${i + 1}` }]),
  [{ text: "⬅️ Asosiy panel", callback_data: "admin:home" }]
]});
async function showAdmin(env, chatId) {
  await sendText(env, chatId,
    "⚙️ <b>BOT BOSHQARUV PANELI</b>\n\nBarcha sozlamalarni shu yerdan boshqarishingiz mumkin.\nMajburiy chatlar, 4 ta e’lon posti va reklama matni kodni o‘zgartirmasdan yangilanadi.",
    mainKeyboard());
}
async function requiredChats(env) {
  return all(env, "SELECT * FROM required_chats ORDER BY id ASC");
}
async function showChats(env, chatId) {
  const items = await requiredChats(env);
  let text = "📢 <b>MAJBURIY OBUNA CHATLARI</b>\n\n";
  if (!items.length) text += "Hozircha chat qo‘shilmagan.\n";
  for (const item of items) text += `• ${html(item.title)} (${html(item.kind)})\n  ID: <code>${html(item.chat_id)}</code>\n`;
  await sendText(env, chatId, text, chatsKeyboard());
}
async function listChatsWithDelete(env, chatId) {
  const items = await requiredChats(env);
  const rows = items.map(item => [{ text: "🗑 " + String(item.title).slice(0, 45), callback_data: `admin:delchat:${item.id}` }]);
  rows.push([{ text: "⬅️ Orqaga", callback_data: "admin:chats" }]);
  await sendText(env, chatId, "O‘chirish uchun chatni tanlang:", { inline_keyboard: rows });
}
async function setState(env, userId, state, payload = "") {
  await query(env, "INSERT INTO user_state(user_id,state,payload,updated_at) VALUES(?,?,?,?) ON CONFLICT(user_id) DO UPDATE SET state=excluded.state,payload=excluded.payload,updated_at=excluded.updated_at", userId, state, payload, Math.floor(Date.now() / 1000));
}
async function getState(env, userId) {
  return first(env, "SELECT state,payload FROM user_state WHERE user_id=?", userId);
}
async function clearState(env, userId) {
  await query(env, "DELETE FROM user_state WHERE user_id=?", userId);
}
async function chatMemberStatus(env, chatId, userId) {
  const result = await tg(env, "getChatMember", { chat_id: chatId, user_id: userId });
  return result.ok ? result.result?.status || null : null;
}
async function userIsMember(env, chatId, userId) {
  const result = await tg(env, "getChatMember", { chat_id: chatId, user_id: userId });
  if (!result.ok) return false;
  const member = result.result || {};
  if (["creator", "administrator", "member"].includes(member.status)) return true;
  return member.status === "restricted" && Boolean(member.is_member);
}
async function checkAllSubscriptions(env, userId) {
  const missing = [];
  for (const item of await requiredChats(env)) {
    if (!await userIsMember(env, item.chat_id, userId)) missing.push(item);
  }
  return missing;
}
function joinKeyboard(missing) {
  const rows = missing.map(item => [{ text: "📢 " + String(item.title).slice(0, 55), url: item.link }]);
  rows.push([{ text: "✅ Obunani tekshirish", callback_data: "sub:check" }]);
  return { inline_keyboard: rows };
}
function mentionUser(from) {
  return `<a href="tg://user?id=${Number(from.id)}">${html(from.first_name || "Foydalanuvchi")}</a>`;
}
async function incrementStat(env, key) {
  await query(env, "INSERT INTO stats(key,value) VALUES(?,1) ON CONFLICT(key) DO UPDATE SET value=value+1", key);
}
async function cooldownAllows(env, chatId, userId) {
  const row = await first(env, "SELECT sent_at FROM cooldowns WHERE chat_id=? AND user_id=?", String(chatId), userId);
  const now = Math.floor(Date.now() / 1000);
  if (row && now - Number(row.sent_at) < COOLDOWN_SECONDS) return false;
  await query(env, "INSERT INTO cooldowns(chat_id,user_id,sent_at) VALUES(?,?,?) ON CONFLICT(chat_id,user_id) DO UPDATE SET sent_at=excluded.sent_at", String(chatId), userId, now);
  return true;
}
async function sendSubscriptionPrompt(env, message, missing) {
  const chatId = message.chat.id;
  await sendText(env, chatId,
    "⚠️ <b>MAJBURIY OBUNA</b>\n\n👤 " + mentionUser(message.from) +
    "\n\nSiz quyidagi majburiy kanal yoki guruhlarning barchasiga obuna bo‘lmagansiz.\nIltimos, obuna bo‘ling va «Obunani tekshirish» tugmasini bosing.",
    joinKeyboard(missing));
  await incrementStat(env, "warnings");
}
async function adminStatsText(env) {
  const chats = await first(env, "SELECT COUNT(*) AS n FROM required_chats");
  const warnings = await first(env, "SELECT value FROM stats WHERE key='warnings'");
  const seen = await first(env, "SELECT value FROM stats WHERE key='messages_seen'");
  return `📊 <b>STATISTIKA</b>\n\nMajburiy chatlar: <b>${chats?.n || 0}</b>\nKuzatilgan xabarlar: <b>${seen?.value || 0}</b>\nYuborilgan ogohlantirishlar: <b>${warnings?.value || 0}</b>`;
}
async function handleAdminText(env, chatId, userId, text) {
  const state = await getState(env, userId);
  if (!state) return false;
  if (text === "/cancel") {
    await clearState(env, userId);
    await sendText(env, chatId, "Bekor qilindi.", mainKeyboard());
    return true;
  }
  if (state.state === "add_chat") {
    const parts = text.split("|").map(v => v.trim());
    if (parts.length < 3) {
      await sendText(env, chatId, "Format noto‘g‘ri.\n\n<code>@kanal | https://t.me/kanal | Kanal nomi</code>\n\nBekor qilish: /cancel");
      return true;
    }
    const [chatRef, link, title] = parts;
    let kind = (parts[3] || "channel").toLowerCase();
    if (!/^https:\/\/t\.me\/(?!joinchat\/)[A-Za-z0-9_+/?-]+$/.test(link) && !/^https:\/\/t\.me\/\+[A-Za-z0-9_-]+$/.test(link)) {
      await sendText(env, chatId, "Havola https://t.me/... ko‘rinishida bo‘lishi kerak. Qayta yuboring yoki /cancel.");
      return true;
    }
    if (!["channel", "group"].includes(kind)) kind = "channel";
    const info = await tg(env, "getChat", { chat_id: chatRef });
    if (!info.ok) {
      await sendText(env, chatId, "Chat topilmadi. Bot chatga qo‘shilganini va ID/@username to‘g‘riligini tekshiring.\nTelegram javobi: " + html(info.description || "xato"));
      return true;
    }
    const realId = String(info.result.id);
    const realTitle = info.result.title || title;
    const me = await tg(env, "getMe");
    const status = me.ok ? await chatMemberStatus(env, realId, me.result.id) : null;
    if (!["administrator", "creator"].includes(status)) {
      await sendText(env, chatId, "⚠️ Bot bu chatda administrator emas. Obunani ishonchli tekshirish uchun botni administrator qilib qo‘shing, keyin qayta yuboring.");
      return true;
    }
    try {
      await query(env, "INSERT INTO required_chats(chat_id,title,link,kind,created_at) VALUES(?,?,?,?,?)", realId, title || realTitle, link, kind, Math.floor(Date.now() / 1000));
      await clearState(env, userId);
      await sendText(env, chatId, "✅ <b>Majburiy chat qo‘shildi!</b>\n\n" + html(realTitle) + "\nID: <code>" + html(realId) + "</code>", mainKeyboard());
    } catch {
      await sendText(env, chatId, "Bu chat avval qo‘shilgan bo‘lishi mumkin. Boshqa chat yuboring yoki /cancel.");
    }
    return true;
  }
  if (state.state === "edit_post") {
    const n = Number(state.payload);
    if (n < 1 || n > MAX_POSTS) {
      await clearState(env, userId);
      await sendText(env, chatId, "Noto‘g‘ri post raqami.");
      return true;
    }
    await setSetting(env, `post${n}`, text);
    await clearState(env, userId);
    await sendText(env, chatId, `✅ ${n}-post saqlandi.`, postsKeyboard());
    return true;
  }
  if (state.state === "edit_ad") {
    await setSetting(env, "ad", text === "/clear" ? "" : text);
    await clearState(env, userId);
    await sendText(env, chatId, text === "/clear" ? "Reklama o‘chirildi." : "✅ Reklama saqlandi.", mainKeyboard());
    return true;
  }
  return false;
}
async function handleCallback(env, cb) {
  const id = cb.id;
  const fromId = Number(cb.from.id);
  const data = cb.data || "";
  const chatId = cb.message?.chat?.id ?? fromId;
  if (data.startsWith("sub:")) {
    if (data === "sub:check") {
      const missing = await checkAllSubscriptions(env, fromId);
      if (!missing.length) {
        await answerCb(env, id, "✅ Obuna tasdiqlandi!");
        await sendText(env, chatId, "✅ " + mentionUser(cb.from) + ", obunangiz tasdiqlandi. Rahmat!");
      } else {
        await answerCb(env, id, "Hali barcha chatlarga obuna bo‘lmagansiz.", true);
      }
    }
    return;
  }
  if (!isOwner(env, fromId)) {
    await answerCb(env, id, "Bu bo‘lim faqat bot egasi uchun.", true);
    return;
  }
  await answerCb(env, id);
  if (data === "admin:home") return showAdmin(env, chatId);
  if (data === "admin:chats") return showChats(env, chatId);
  if (data === "admin:addchat") {
    await setState(env, fromId, "add_chat");
    return sendText(env, chatId, "➕ <b>Majburiy kanal/guruh qo‘shish</b>\n\nAvval botni kerakli chatga administrator qilib qo‘shing. So‘ng quyidagi formatda yuboring:\n\n<code>@username | https://t.me/username | Ko‘rinadigan nom | channel</code>\n\nGuruh uchun oxirgi qiymatni <code>group</code> qiling. Yopiq chatda -100... ID va taklif havolasini kiriting.\n\nBekor qilish: /cancel");
  }
  if (data === "admin:listchats") return listChatsWithDelete(env, chatId);
  const del = data.match(/^admin:delchat:(\d+)$/);
  if (del) {
    await query(env, "DELETE FROM required_chats WHERE id=?", Number(del[1]));
    return sendText(env, chatId, "🗑 Majburiy chat ro‘yxatdan o‘chirildi.", chatsKeyboard());
  }
  if (data === "admin:posts") {
    let text = "📝 <b>POSTLARNI SOZLASH</b>\n\n";
    for (let i = 1; i <= MAX_POSTS; i++) text += `<b>${i}-post:</b>\n${html(await setting(env, `post${i}`))}\n\n`;
    return sendText(env, chatId, text, postsKeyboard());
  }
  const post = data.match(/^admin:post:([1-4])$/);
  if (post) {
    await setState(env, fromId, "edit_post", post[1]);
    return sendText(env, chatId, `${post[1]}-post uchun yangi matnni yuboring. Bekor qilish: /cancel`);
  }
  if (data === "admin:ad") {
    await setState(env, fromId, "edit_ad");
    const current = await setting(env, "ad");
    return sendText(env, chatId, "📣 <b>REKLAMA MATNI</b>\n\nHozirgi reklama:\n" + (current ? html(current) : "Reklama kiritilmagan.") + "\n\nYangi reklama matnini yuboring. O‘chirish uchun /clear, bekor qilish uchun /cancel.");
  }
  if (data === "admin:stats") return sendText(env, chatId, await adminStatsText(env), mainKeyboard());
  if (data === "admin:help") {
    return sendText(env, chatId,
      "ℹ️ <b>YORDAM</b>\n\n• Guruhdagi xabarlarni ko‘rishi uchun BotFather’da Privacy Mode = Disable bo‘lishi kerak.\n• Har bir majburiy kanal/guruhda bot administrator bo‘lishi shart.\n• Bot admin bo‘lmasa foydalanuvchi xabarini o‘chira olmaydi va yozish huquqini cheklay olmaydi.\n• Bot faqat yangi xabarlarni ko‘radi.\n• E’lonlar foydalanuvchi xabari o‘chirilganini bildirmaydi; bot alohida ogohlantirish yuboradi.",
      mainKeyboard());
  }
}
async function handleGroupMessage(env, message) {
  const chat = message.chat || {};
  const from = message.from || {};
  if (!chat.id || !from.id || from.is_bot || chat.type === "private") return;
  await incrementStat(env, "messages_seen");
  const missing = await checkAllSubscriptions(env, from.id);
  if (!missing.length) return;
  if (!await cooldownAllows(env, chat.id, from.id)) return;
  for (let i = 1; i <= MAX_POSTS; i++) {
    const post = (await setting(env, `post${i}`)).trim();
    if (post) await sendText(env, chat.id, html(post));
  }
  const ad = (await setting(env, "ad")).trim();
  if (ad) await sendText(env, chat.id, html(ad));
  await sendSubscriptionPrompt(env, message, missing);
}
async function handleUpdate(env, update) {
  await ensureDefaults(env);
  if (update.callback_query) return handleCallback(env, update.callback_query);
  if (!update.message) return;
  const message = update.message;
  const chatId = message.chat?.id;
  const userId = message.from?.id;
  const text = String(message.text || "").trim();
  if (message.chat?.type === "private" && userId && isOwner(env, userId)) {
    if (text === "/start" || text === "/admin") {
      await clearState(env, userId);
      return showAdmin(env, chatId);
    }
    if (await handleAdminText(env, chatId, userId, text)) return;
    return sendText(env, chatId, "Admin panelni ochish: /admin\nBekor qilish: /cancel", mainKeyboard());
  }
  return handleGroupMessage(env, message);
}
async function safeEqual(a, b) {
  if (typeof a !== "string" || typeof b !== "string" || a.length !== b.length) return false;
  const encoder = new TextEncoder();
  const [x, y] = [encoder.encode(a), encoder.encode(b)];
  let diff = 0;
  for (let i = 0; i < x.length; i++) diff |= x[i] ^ y[i];
  return diff === 0;
}

export default {
  async fetch(request, env) {
    if (!env.BOT_TOKEN || !env.OWNER_ID || !env.WEBHOOK_SECRET || !env.DB) {
      return new Response("Bot sozlanmagan: BOT_TOKEN, OWNER_ID, WEBHOOK_SECRET va D1 DB talab qilinadi.", { status: 503 });
    }
    const url = new URL(request.url);
    if (request.method === "GET" && url.pathname === "/") {
      return new Response("Telegram bot webhook server ishlayapti.", { headers: { "content-type": "text/plain; charset=utf-8" } });
    }
    if (request.method !== "POST" || url.pathname !== "/telegram-webhook") {
      return new Response("Not found", { status: 404 });
    }
    const received = request.headers.get("X-Telegram-Bot-Api-Secret-Token") || "";
    if (!await safeEqual(received, env.WEBHOOK_SECRET)) return new Response("Forbidden", { status: 403 });
    try {
      const update = await request.json();
      await handleUpdate(env, update);
      return new Response("OK");
    } catch (error) {
      console.error("Telegram update error:", error);
      return new Response("Internal error", { status: 500 });
    }
  }
};
