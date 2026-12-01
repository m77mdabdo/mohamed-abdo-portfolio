# CI/CD — الاختبارات والنشر التلقائي

الملف: `.github/workflows/ci.yml`. يعمل مع كل push على `main`، ومع كل Pull Request، ويدوياً من تبويب **Actions › CI › Run workflow**.

## ما الذي يُفحص (CI)

| المهمة | الخطوات | تفشل لو |
|---|---|---|
| **Tests** | PHP 8.4 + `composer install` + `npm ci` + `npm run build` + `php artisan test` (SQLite في الذاكرة) | أي اختبار فشل |
| **Lint and static analysis** | `vendor/bin/pint --test` + Larastan (`phpstan`) + `npm run typecheck` | تنسيق أو خطأ نوع |
| **Dependency audit** | `composer audit --locked` + `npm audit --audit-level=moderate` | ظهور ثغرة معروفة في أي مكتبة |

لا تحتاج أي إعداد: الاختبارات لا تستخدم قاعدة بياناتك ولا `.env` الحقيقي.

## النشر التلقائي (CD) — مقفول افتراضياً

مهمة **Deploy to production** تعمل فقط عندما:

1. يكون الحدث push على `main`،
2. وتنجح المهام الثلاث السابقة،
3. ويكون المتغير `DEPLOY_ENABLED` = `true`.

وقتها:

1. تبني الواجهة (`npm ci && npm run build`) داخل GitHub نفسه، لأن السيرفر ليس عليه Node.
2. تحزم الملفات المتتبَّعة في Git + `public/build` في `release.tar.gz` (بدون `.env` أو `vendor` أو `node_modules`).
3. ترفع الحزمة و`deploy/remote-deploy.sh` إلى `DEPLOY_PATH` (مثل `~/apps/mohamedabdoo`) وتشغّله.

`deploy/remote-deploy.sh` على السيرفر:

- يفك الحزمة في `releases/<الوقت>-<commit>` ويربطها بـ `shared/.env` و`shared/storage` (الصور المرفوعة والنسخ الاحتياطية والسجلات لا تضيع مع أي نشر).
- `composer install --no-dev`، ويرفض الإكمال لو `.env` فيه `APP_DEBUG=true` أو `APP_ENV` غير production.
- نسخة احتياطية للقاعدة قبل أي migration جديدة (ويتوقف لو فشلت)، ثم `migrate`، واستيراد المحتوى الأصلي في أول تثبيت فقط.
- `optimize` ثم يحوّل الرابط `current` للنسخة الجديدة دفعة واحدة، فلا يرى الزائر موقعاً نصف محدَّث.
- يحتفظ بآخر 5 نسخ. للرجوع لنسخة سابقة: `ln -sfn ~/apps/mohamedabdoo/releases/<القديمة> ~/apps/mohamedabdoo/current`.
- ينتهي بـ `portfolio:preflight` ليعرض ما تبقى (البريد، حساب المالك…) دون إسقاط النشر.

مجلد الدومين يشير للنسخة الحالية: `~/domains/mohamedabdoo.com/public_html -> ~/apps/mohamedabdoo/current/public`.

### التفعيل (مرة واحدة)

1. على السيرفر (Hostinger › Advanced › SSH Access): أنشئ مفتاح SSH مخصصاً للنشر وأضف الجزء العام إلى `~/.ssh/authorized_keys`.
2. في GitHub: **Settings › Environments › New environment** باسم `production` (يُفضّل تفعيل «Required reviewers» لو عايز توافق على كل نشر).
3. في **Settings › Secrets and variables › Actions**:

| النوع | الاسم | القيمة |
|---|---|---|
| Secret | `DEPLOY_HOST` | عنوان السيرفر |
| Secret | `DEPLOY_PORT` | منفذ SSH (Hostinger غالباً 65002) |
| Secret | `DEPLOY_USER` | مستخدم SSH |
| Secret | `DEPLOY_PATH` | مجلد التطبيق على السيرفر: `/home/<user>/apps/mohamedabdoo` |
| Secret | `DEPLOY_SSH_KEY` | المفتاح الخاص لمفتاح النشر |
| Secret | `DEPLOY_KNOWN_HOSTS` | ناتج `ssh-keyscan -p <port> <host>` |
| Variable | `DEPLOY_ENABLED` | `true` |

لإيقاف النشر التلقائي في أي وقت: غيّر `DEPLOY_ENABLED` إلى `false`.
