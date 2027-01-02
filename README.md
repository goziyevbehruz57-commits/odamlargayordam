# Odamlarga yordam — Telegram bot

Bot PHP'dan JavaScript'ga o'tkazildi: Cloudflare Workers webhook + Cloudflare D1 ma'lumotlar bazasi.

## Funksiyalar
- Majburiy kanal/guruh obunasini tekshirish
- Guruhdagi yangi xabarlarni kuzatish va obuna bo'lmaganlarga ogohlantirish
- Har bir foydalanuvchi/guruh uchun 30 daqiqalik ogohlantirish oralig'i
- Admin panel: majburiy chat qo'shish/o'chirish, 4 ta post matnini tahrirlash, reklama, statistika va yordam
- Barcha sozlamalar va holatlar D1 bazasida saqlanadi

## Joylashuv
- `worker/src/index.js` — botning JavaScript kodi
- `worker/schema.sql` — D1 jadvallari
- `worker/wrangler.toml` — Cloudflare Worker konfiguratsiyasi

## Ishga tushirish uchun zarur bir martalik ulash
GitHub kodni saqlaydi; Cloudflare Workers webhookni qabul qiladi va kodni GitHub'dan avtomatik deploy qilishi mumkin.

1. Cloudflare hisobiga kiring: https://dash.cloudflare.com/
2. Workers & Pages → Create application → GitHub orqali `odamlargayordam` repozitoriyasini ulang.
3. Project root directory sifatida `worker` ni belgilang va deploy qiling.
4. Cloudflare D1 bo'limida `odamlargayordam-db` nomli database yarating.
5. Database ID ni `worker/wrangler.toml` dagi `database_id` o'rniga yozib GitHub'ga commit qiling. Keyin qayta deploy qiling.
6. D1 → Console bo'limida `worker/schema.sql` faylining SQL kodini bir marta ishga tushiring.
7. Worker → Settings → Variables and Secrets bo'limida:
   - `BOT_TOKEN` — BotFather bergan yangi bot tokeni (Secret)
   - `WEBHOOK_SECRET` — o'zingiz yaratgan tasodifiy 32–64 belgili maxfiy qiymat (Secret)
   - `OWNER_ID` — `9046532648` (Text)
8. Worker URL manzilingiz `https://<worker-nomi>.<account>.workers.dev` ko'rinishida bo'ladi. Webhookni Telegram Bot API `setWebhook` metodi orqali shu URL + `/telegram-webhook` ga o'rnating; `secret_token` qiymati `WEBHOOK_SECRET` bilan bir xil bo'lsin.
9. BotFather → `/setprivacy` → Disable. Botni majburiy kanallarga/guruhlarga administrator qilib qo'shing.

## Muhim eslatmalar
- PHP kodi olib tashlandi; bot JavaScript Worker'da ishlaydi.
- Workers Free rejasi hozir kuniga 100,000 so'rovni o'z ichiga oladi; D1 ham bepul limitlarga ega. Limit oshsa, ayrim so'rovlar vaqtincha bajarilmaydi.
- Bot xabarlarni o'chirmaydi yoki yozish huquqini cheklamaydi; faqat ogohlantirish yuboradi.
- Eski bot tokeni chatda oshkor bo'lgan. Uni BotFather orqali bekor qilib, yangisini ishlating. Tokenni chatga yoki GitHub kodiga yozmang.
