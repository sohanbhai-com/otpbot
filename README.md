# Telegram Store Bot — Vercel

## ফাইল (কোনো ফোল্ডার নেই, সব রুটে)
`index.php admin.php install.php fix.php store.php vercel.json`

## ডিপ্লয়
1. GitHub repo-র রুটে সব ফাইল আপলোড করুন।
2. Vercel → Add New → Project → repo Import → Framework: **Other** → Deploy।
3. Vercel প্রজেক্ট → **Storage** → **Upstash Redis** (Marketplace) তৈরি করে প্রজেক্টে Connect করুন। এতে `KV_REST_API_URL` ও `KV_REST_API_TOKEN` নিজে যোগ হয়।
4. প্রজেক্ট → **Settings → Environment Variables**: `GEMINI_API_KEY` = আপনার Gemini key।
5. **Deployments → Redeploy** দিন (env ও Redis চালু হতে)।
6. `https://আপনার-প্রজেক্ট.vercel.app/install` খুলুন। Bot URL = `https://আপনার-প্রজেক্ট.vercel.app` (শেষে `/` ছাড়া)।
7. সমস্যা হলে `/fix`, অ্যাডমিন প্যানেল `/admin`।

## প্রোডাক্ট
Vercel-এ ফাইল সেভ করা যায় না, তাই প্রোডাক্টের **ছবি ও ডেলিভারি ফাইল সরাসরি ডাউনলোড URL** দিয়ে দিতে হয় (GitHub Releases, Catbox, Dropbox `?dl=1` ইত্যাদি, ৫০MB পর্যন্ত)।

## Emonpay
Admin → Settings → Emonpay Links এ প্রতি লাইনে `দাম|লিংক` দিন, আর Admin Telegram ID দিন (বটে `/myid` লিখলে পাবেন)।

## নোট
- Gemini key কখনো কোডে/GitHub-এ রাখবেন না, শুধু Vercel env বা Admin Settings-এ।
- Admin Settings-এ মডেল ঘরে ডিফল্ট `gemini-flash-latest` আছে, দরকারে বদলানো যায়।
- Upstash ফ্রি প্ল্যানে প্রতিটি টেবিল (users/orders ইত্যাদি) প্রায় ১MB পর্যন্ত রাখা যায়।
