# Telegram bot — PHP hosting

Original yuklangan PHP bot saqlandi va maxfiy sozlamalar koddan chiqarildi. Bot tokeni yoki webhook siri GitHub'ga yozilmaydi.

## Talablar
- PHP 8.1+
- cURL va PDO SQLite kengaytmalari
- HTTPS va doimiy yoziladigan disk

## Hosting Environment Variables
- BOT_TOKEN — BotFather'dan olingan yangi token
- ADMIN_ID — 9046532648
- WEBHOOK_SECRET — uzun tasodifiy maxfiy qiymat

## Joylash
bot/index.php faylini PHP hostingda HTTPS orqali ochiladigan manzilga joylang. So‘ng webhook o‘rnating (qiymatlarni faqat hosting terminalida yoki o‘zingizning brauzeringizda to‘ldiring):

https://api.telegram.org/bot<TOKEN>/setWebhook?url=https://<DOMAIN>/index.php&secret_token=<WEBHOOK_SECRET>

Botning o‘zi PHP hostingda ishlaydi. Vercel PHP hosting emas va bu PDO SQLite fayl bazasi Vercel serverless muhitida doimiy saqlanmaydi. Shuning uchun ushbu PHP versiyasini Vercel'ga joylashning o‘zi ishlaydigan bot bermaydi; PHP hosting kerak. Vercel'da ishlatish uchun alohida Node.js + tashqi PostgreSQL versiyasi kerak bo‘ladi.

## Bot sozlamalari
- Botni majburiy obuna tekshiriladigan kanal/guruhlarga administrator qilib qo‘shing.
- Guruh xabarlarini kuzatish uchun BotFather'da Privacy Mode'ni Disable qiling.
- Bot guruhda administrator bo‘lmasa, foydalanuvchi xabarini o‘chirmaydi va yozish huquqini cheklamaydi; faqat ogohlantirish yuboradi.
- /admin orqali kanallar, 4 ta post, reklama va statistikani boshqaring.

## Xavfsizlik
Chatga yuborilgan avvalgi tokenni BotFather orqali bekor qilib, yangisini oling. Yangi tokenni GitHub'ga yoki chatga kiritmang.
