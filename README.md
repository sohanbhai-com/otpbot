# Telegram Store Bot (No Database) — Render Deploy

ডাটাবেস লাগে না। ডেটা JSON ফাইলে থাকে (`DATA_DIR`), আপলোড ফাইল `uploads/` এ।

## GitHub → Render
1. এই সব ফাইল GitHub repo-র রুটে আপলোড করুন (কোনো ফোল্ডার দরকার নেই)।
2. Render → **New → Blueprint** → repo সিলেক্ট করুন (`render.yaml` নিজে সব সেট করবে)।
   - অথবা **New → Web Service → Docker** বানিয়ে নিচে Disk যোগ করুন:
     **Disk → Mount Path: `/var/data`**, Environment: `DATA_ROOT=/var/data`
3. ডিপ্লয় হলে `https://YOUR-APP.onrender.com/install.php` খুলুন:
   - অ্যাডমিন ইউজার/পাসওয়ার্ড, Bot Token, আর **Bot URL = `https://YOUR-APP.onrender.com`** (শেষে `/` ছাড়া)
4. সমস্যা হলে `https://YOUR-APP.onrender.com/fix.php` চালান।
5. অ্যাডমিন প্যানেল: `/admin.php`

## জরুরি
- **Persistent Disk ছাড়া** (ফ্রি প্ল্যান) প্রতিটি রিডিপ্লয়/রিস্টার্টে সব ডেটা ও আপলোড মুছে যায়। প্রোডাকশনে Starter + Disk ব্যবহার করুন।
- ফ্রি প্ল্যানে সার্ভিস ১৫ মিনিট নিষ্ক্রিয় থাকলে ঘুমিয়ে যায়, বটের উত্তর দিতে দেরি হবে।
- Bot Token/API key কখনো GitHub-এ কমিট করবেন না (এগুলো অ্যাডমিন প্যানেলে সেট হয়, ফাইলে নয়)।
