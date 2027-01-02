# Telegram bot — majburiy obuna va guruh ogohlantirish

Loyiha PHP 8.1+ va SQLite asosidagi Telegram webhook botidir.

## Fayllar
- `bot/index.php` — botning asosiy kodi.
- `bot/bot.sqlite` — ishga tushganda avtomatik yaratiladigan ma'lumotlar bazasi (GitHub'ga joylanmaydi).

## Muhim
GitHub kodni saqlaydi, lekin PHP webhook botini 24/7 ishga tushirmaydi. Bot uchun HTTPS manzilli PHP 8.1+ hosting va yozish mumkin bo'lgan doimiy disk kerak. GitHub Pages PHP'ni qo'llamaydi. (GitHub hujjati: https://docs.github.com/en/pages/getting-started-with-github-pages/creating-a-github-pages-site)

## Hostingda kerak bo'ladigan sozlamalar
- `BOT_TOKEN` — BotFather orqali olingan yangi token. Uni GitHub fayliga yoki chatga yozmang.
- `OWNER_ID` — admin Telegram ID. Standart qiymat: `9046532648`.
- `WEBHOOK_SECRET` — webhook uchun maxfiy tasodifiy qiymat (kamida 32 belgi).
- `DB_FILE` — ixtiyoriy SQLite fayl yo'li.

PHP kengaytmalari: `curl`, `pdo_sqlite`, `mbstring`.

## Webhook
Hosting URL'ingiz, masalan, `https://example.com/bot/index.php` bo'lsa, Telegram Bot API `setWebhook` metodida:
- `url`: hostingdagi shu HTTPS URL
- `secret_token`: `WEBHOOK_SECRET` bilan aynan bir xil qiymat

Webhook o'rnatilgach, `getWebhookInfo` orqali holatini tekshiring.

## Ishga tushirish
1. Bot tokenini avvalgi oshkor bo'lgan token o'rniga BotFather'da yangilang.
2. Hostingda yuqoridagi environment variables'ni kiriting.
3. Botni majburiy kanal/guruhlarga administrator qilib qo'shing.
4. BotFather'da guruh xabarlarini kuzatish uchun Privacy Mode'ni o'chiring.
5. Webhookni o'rnating va Telegram'da botga `/start` yuboring.

Bot xabarni o'chirmaydi yoki foydalanuvchining yozish huquqini cheklamaydi; u sozlangan ogohlantirish xabarlarini yuboradi.
