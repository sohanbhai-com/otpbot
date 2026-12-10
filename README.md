# Telegram Store Bot — Vercel (ফাইল স্টোরেজ, Redis ছাড়া)

সব ফাইল রুটে: index.php admin.php install.php fix.php store.php vercel.json

## Vercel → Settings → Environment Variables
ADMIN_USER, ADMIN_PASS, BOT_TOKEN, BOT_URL (https://আপনার-প্রজেক্ট.vercel.app, শেষে / ছাড়া), GEMINI_API_KEY
ঐচ্ছিক: SET_EMONPAY_LINKS (প্রতি লাইনে দাম|লিংক), SET_ADMIN_TG_ID, SET_NAGORIK_KEY, APP_SECRET

ডিপ্লয়ের পর /fix খুলুন (ওয়েবহুক সেট হবে), অ্যাডমিন /admin।

সতর্কতা: ডেটা /tmp এ থাকে, Vercel ফাংশন রিস্টার্ট হলে প্রোডাক্ট/অর্ডার/ইউজার মুছে যায়।
