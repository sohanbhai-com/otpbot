# Render-এ আপলোডের গাইড (ফ্ল্যাট ভার্সন, কোনো ফোল্ডার নেই)

## কী কী বদলেছে
- `admin/` ফোল্ডারের ফাইলগুলো এখন রুটে, নামের শুরুতে `admin_` যোগ হয়েছে।
  - `admin/index.php` -> `admin_index.php`
  - `admin/install.php` -> `admin_install.php`
  - `admin/_boot.php` -> `admin_boot.php`, `admin/_nav.php` -> `admin_nav.php`
  - `admin/assets/panel.css` -> `admin_panel.css`, `panel.js` -> `admin_panel.js`
- সব include/redirect/লিংক নতুন নামে ঠিক করা হয়েছে। পুরোনো `/admin/...` লিংক খুললে নিজে থেকে নতুন লিংকে চলে যাবে।
- বাকি সব কোড আগের মতোই আছে।
- নতুন ফাইল: `Dockerfile`, `start.sh` (Render PHP চালানোর জন্য দরকার)।

## GitHub-এ আপলোড
সব ফাইল একসাথে সিলেক্ট করে রিপোজিটরির রুটে আপলোড করুন (`.htaccess` লুকানো ফাইল, তাই "hidden files দেখান" অন করে নিন)।

## Render সেটআপ
1. New + -> **Web Service** -> GitHub রিপো সিলেক্ট করুন।
2. **Language/Runtime: Docker** সিলেক্ট করুন (Build/Start কমান্ড লাগবে না)।
3. **Disks -> Add Disk** (ডাটা মুছে না যাওয়ার জন্য এটাই জরুরি):
   - Mount Path: `/var/www/html/data`
   - Size: 1 GB যথেষ্ট
4. Deploy করুন।
5. খুলুন: `https://আপনার-সার্ভিস.onrender.com/admin_install.php` -> অ্যাডমিন ইউজার/পাসওয়ার্ড দিয়ে ইনস্টল।
6. অ্যাডমিন লগইন: `https://আপনার-সার্ভিস.onrender.com/admin` (এটা নিজে থেকে `/admin_index.php` তে চলে যাবে)

## ডাটা সম্পর্কে গুরুত্বপূর্ণ
- ইউজার, অর্ডার, ডিপোজিট, সেটিংস সব `data` ফোল্ডারে ফাইল হিসেবে সেভ হয়।
- **Render-এর Disk ছাড়া** প্রতিবার Deploy বা রিস্টার্টে `data` মুছে যায়। তাই Disk লাগাতেই হবে (Disk শুধু paid প্ল্যানে পাওয়া যায়)।
- Disk লাগালে নতুন কোড Deploy করলেও ডাটা থেকে যায়।
- বিকল্প: Disk অন্য পাথে লাগালে Environment Variable `DATA_DIR` সেই পাথে সেট করুন।


## নতুন লিংক
- অ্যাডমিন: `/admin` লিখলেই `admin_index.php` খুলবে।
- API: `https://আপনার-সাইট.com/api.php`
