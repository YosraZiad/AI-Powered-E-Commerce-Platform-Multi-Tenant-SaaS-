# تقرير اختبار الواجهات (APIs) لمشروع المتجر الإلكتروني متعدد المستأجرين

## ما تم إنجازه

- تم بناء جميع واجهات برمجة التطبيقات (APIs) الأساسية:
  - واجهات المصادقة (تسجيل، دخول، بياناتي، تسجيل خروج)
  - واجهات المنتجات (عرض، إضافة، تعديل، حذف)
  - واجهات التصنيفات (عرض، إضافة)
  - واجهات السلة (عرض، إضافة عنصر، تعديل عنصر، حذف عنصر)
  - واجهات الطلبات (عرض، ملخص، تصدير، تفاصيل، تنفيذ الطلب، تحديث الحالة)
  - حماية الواجهات بالصلاحيات (مستخدم، أدمن)
  - عزل البيانات حسب المستأجر (Tenant)

---

## خطوات اختبار الواجهات مع أمثلة (Postman)

### 1. المصادقة (Authentication)

#### تسجيل مستخدم جديد
- **POST** `/api/auth/register`
- **Body:**
```json
{
  "name": "Test User",
  "email": "test@example.com",
  "password": "password",
  "password_confirmation": "password"
}
```

#### تسجيل الدخول
- **POST** `/api/auth/login`
- **Body:**
```json
{
  "email": "test@example.com",
  "password": "password"
}
```
- **Response:**
  - احفظ التوكن (token) لاستخدامه في باقي الطلبات.

#### بيانات المستخدم الحالي
- **GET** `/api/auth/me`
- **Headers:**
  - Authorization: Bearer {token}

#### تسجيل الخروج
- **POST** `/api/auth/logout`
- **Headers:**
  - Authorization: Bearer {token}

---

### 2. المنتجات (Products)

#### عرض جميع المنتجات
- **GET** `/api/products`

#### عرض منتج محدد
- **GET** `/api/products/{id}`

#### إضافة منتج (أدمن فقط)
- **POST** `/api/products`
- **Headers:**
  - Authorization: Bearer {admin_token}
- **Body:**
```json
{
  "name": "منتج جديد",
  "price": 100,
  "category_id": 1
}
```

#### تعديل منتج (أدمن فقط)
- **PATCH** `/api/products/{id}`
- **Headers:**
  - Authorization: Bearer {admin_token}
- **Body:**
```json
{
  "price": 120
}
```

#### حذف منتج (أدمن فقط)
- **DELETE** `/api/products/{id}`
- **Headers:**
  - Authorization: Bearer {admin_token}

---

### 3. التصنيفات (Categories)

#### عرض جميع التصنيفات
- **GET** `/api/categories`

#### عرض تصنيف محدد
- **GET** `/api/categories/{id}`

#### إضافة تصنيف (أدمن فقط)
- **POST** `/api/categories`
- **Headers:**
  - Authorization: Bearer {admin_token}
- **Body:**
```json
{
  "name": "تصنيف جديد"
}
```

---

### 4. السلة (Cart)

#### عرض سلة المستخدم
- **GET** `/api/carts/me`
- **Headers:**
  - Authorization: Bearer {token}

#### إضافة عنصر للسلة
- **POST** `/api/carts/me/items`
- **Headers:**
  - Authorization: Bearer {token}
- **Body:**
```json
{
  "product_id": 1,
  "quantity": 2
}
```

#### تعديل عنصر في السلة
- **PATCH** `/api/carts/me/items/{itemId}`
- **Headers:**
  - Authorization: Bearer {token}
- **Body:**
```json
{
  "quantity": 3
}
```

#### حذف عنصر من السلة
- **DELETE** `/api/carts/me/items/{itemId}`
- **Headers:**
  - Authorization: Bearer {token}

---

### 5. الطلبات (Orders)

#### عرض جميع الطلبات
- **GET** `/api/orders`
- **Headers:**
  - Authorization: Bearer {token}

#### ملخص الطلبات
- **GET** `/api/orders/summary`
- **Headers:**
  - Authorization: Bearer {token}

#### تصدير الطلبات (CSV)
- **GET** `/api/orders/export`
- **Headers:**
  - Authorization: Bearer {token}

#### تفاصيل طلب
- **GET** `/api/orders/{id}`
- **Headers:**
  - Authorization: Bearer {token}

#### تنفيذ الطلب (Checkout)
- **POST** `/api/orders/checkout`
- **Headers:**
  - Authorization: Bearer {token}

#### تحديث حالة الطلب (أدمن فقط)
- **PATCH** `/api/orders/{id}/status`
- **Headers:**
  - Authorization: Bearer {admin_token}
- **Body:**
```json
{
  "status": "shipped"
}
```

---

## ملاحظات عامة للاختبار
- يجب تمرير tenant في الهيدر أو الدومين حسب إعداد المشروع.
- كل مستخدم يرى بياناته فقط حسب المستأجر.
- اختبر صلاحيات الأدمن مقابل المستخدم العادي.
- تحقق من صحة الاستجابات والرسائل.

---

## تم التنفيذ بواسطة فريق التطوير
