# 🚀 AI-Powered E-Commerce Platform (Multi-Tenant SaaS)

## نظرة عامة

منصة E-Commerce متعددة المستأجرين مدعومة بالذكاء الاصطناعي، يمكن بيعها لأي متجر في أي قطاع.

## التقنيات المستخدمة

### Backend
- **Laravel** 10.x
- **PHP** 8.2+
- **MySQL/PostgreSQL**

### Frontend
- **React** 18.x
- **TypeScript**
- **React Router**
- **Axios**

### AI Integration
- **OpenAI API** (GPT-4)

### Payment
- **Stripe**

## البنية المعمارية

```
AI-Powered E-Commerce Platform/
├── ecommerce-api/          # Laravel Backend
├── ecommerce-frontend/    # React Frontend
└── docs/                   # الوثائق
```

## البدء السريع

### 1. إعداد Backend (Laravel)
```bash
cd ecommerce-api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

### 2. إعداد Frontend (React)
```bash
cd ecommerce-frontend
npm install
npm start
```

## المميزات

- ✅ Multi-Tenant Architecture
- ✅ AI-Powered Recommendations
- ✅ AI Chatbot
- ✅ Multi-Sector Support
- ✅ Payment Integration (Stripe)

## الوثائق

- `ARCHITECTURE.md` - البنية المعمارية
- `TASKS.md` - قائمة المهام
- `PROJECT_1_PLAN.md` - خطة المشروع
- `SETUP_GUIDE.md` - دليل الإعداد

## الترخيص

MIT License

