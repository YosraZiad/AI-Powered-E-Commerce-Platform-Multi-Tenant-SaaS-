# 🛠️ دليل إعداد البيئة التطويرية

## المتطلبات الأساسية

### للـ Backend (Laravel):
- ✅ **PHP** >= 8.1
- ✅ **Composer** (Package Manager لـ PHP)
- ✅ **MySQL** أو **PostgreSQL** (قاعدة البيانات)
- ✅ **Git** (للتحكم في الإصدارات)

### للـ Frontend (React):
- ✅ **Node.js** >= 18.x
- ✅ **npm** أو **yarn** (Package Manager لـ JavaScript)

---

## لماذا نحتاج Node.js؟

المشروع **Full-Stack** يتكون من جزئين:

### 1. Backend (Laravel) - PHP
```
ecommerce-api/
├── يحتاج: PHP + Composer
└── يعمل على: http://localhost:8000
```

### 2. Frontend (React) - JavaScript
```
ecommerce-frontend/
├── يحتاج: Node.js + npm
└── يعمل على: http://localhost:3000
```

**الـ Frontend (React) يحتاج Node.js لأنه:**
- React مبني على JavaScript
- npm/yarn يحتاج Node.js
- Build tools (Webpack, Vite) تحتاج Node.js

---

## خطوات الإعداد

### 1. تثبيت PHP (إذا لم يكن مثبت)
```bash
# تحقق من الإصدار
php --version

# يجب أن يكون >= 8.1
```

### 2. تثبيت Composer (إذا لم يكن مثبت)
```bash
# تحقق من الإصدار
composer --version

# تحميل من: https://getcomposer.org/
```

### 3. تثبيت Node.js (مطلوب للـ Frontend)
```bash
# تحقق من الإصدار
node --version
# يجب أن يكون >= 18.x

# تحقق من npm
npm --version

# تحميل من: https://nodejs.org/
```

### 4. إعداد قاعدة البيانات
```bash
# MySQL أو PostgreSQL
# إنشاء Database جديد
```

### 5. إعداد Git
```bash
# تحقق من الإصدار
git --version

# تحميل من: https://git-scm.com/
```

---

## هيكل المشروع الكامل

```
AI-Powered E-Commerce Platform/
├── ecommerce-api/              # Laravel Backend
│   ├── app/
│   ├── database/
│   ├── routes/
│   └── composer.json          # يحتاج Composer
│
├── ecommerce-frontend/         # React Frontend
│   ├── src/
│   ├── public/
│   └── package.json           # يحتاج Node.js
│
└── docs/                      # الوثائق
    ├── ARCHITECTURE.md
    ├── TASKS.md
    └── SETUP_GUIDE.md
```

---

## ملخص

| الجزء | التقنية | يحتاج |
|-------|---------|-------|
| Backend | Laravel (PHP) | PHP + Composer |
| Frontend | React (JavaScript) | Node.js + npm |
| Database | MySQL/PostgreSQL | MySQL/PostgreSQL |
| Version Control | Git | Git |

---

## الخطوات التالية

بعد التأكد من تثبيت كل شيء:

1. ✅ إنشاء مشروع Laravel
2. ✅ إنشاء مشروع React
3. ✅ ربطهما معاً

---

*آخر تحديث: [تاريخ اليوم]*

