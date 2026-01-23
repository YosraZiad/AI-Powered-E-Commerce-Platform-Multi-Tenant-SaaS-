# 🏗️ البنية المعمارية للمشروع

## نظرة عامة

منصة E-Commerce متعددة المستأجرين (Multi-Tenant) مدعومة بالذكاء الاصطناعي.

---

## البنية المعمارية العامة

```
┌─────────────────────────────────────────────────────────┐
│                    Frontend Layer (React)                │
│  ┌──────────────┐  ┌──────────────┐  ┌──────────────┐ │
│  │ Store Front  │  │ Admin Panel  │  │ Super Admin  │ │
│  │  (Customer)  │  │  (Tenant)    │  │  (Platform)  │ │
│  └──────────────┘  └──────────────┘  └──────────────┘ │
└─────────────────────────────────────────────────────────┘
                        │
                        ▼
┌─────────────────────────────────────────────────────────┐
│                    API Gateway                           │
│  (Authentication, Rate Limiting, Tenant Detection)      │
└─────────────────────────────────────────────────────────┘
                        │
        ┌───────────────┼───────────────┐
        ▼               ▼               ▼
┌──────────────┐ ┌──────────────┐ ┌──────────────┐
│   Core API   │ │   AI Service │ │ Payment API  │
│   (Laravel)  │ │  (OpenAI)    │ │  (Stripe)    │
└──────────────┘ └──────────────┘ └──────────────┘
        │               │               │
        └───────────────┼───────────────┘
                        ▼
┌─────────────────────────────────────────────────────────┐
│              Multi-Tenant Database                      │
│  (Shared Schema with tenant_id isolation)               │
└─────────────────────────────────────────────────────────┘
```

---

## Frontend Structure (React)

```
ecommerce-frontend/
├── src/
│   ├── components/          # Components قابلة لإعادة الاستخدام
│   │   ├── common/         # Components عامة
│   │   ├── products/       # Components المنتجات
│   │   ├── cart/           # Components السلة
│   │   └── layout/         # Components التخطيط
│   │
│   ├── pages/              # صفحات التطبيق
│   │   ├── HomePage.tsx
│   │   ├── ProductsPage.tsx
│   │   ├── ProductDetailsPage.tsx
│   │   ├── CartPage.tsx
│   │   ├── CheckoutPage.tsx
│   │   ├── LoginPage.tsx
│   │   └── DashboardPage.tsx
│   │
│   ├── contexts/            # React Contexts
│   │   ├── TenantContext.tsx
│   │   ├── AuthContext.tsx
│   │   └── CartContext.tsx
│   │
│   ├── services/            # API Services
│   │   ├── api.ts           # Axios configuration
│   │   ├── productService.ts
│   │   ├── cartService.ts
│   │   └── authService.ts
│   │
│   ├── hooks/               # Custom Hooks
│   │   ├── useProducts.ts
│   │   ├── useCart.ts
│   │   └── useAuth.ts
│   │
│   ├── utils/               # Utility Functions
│   │   ├── formatters.ts
│   │   └── validators.ts
│   │
│   ├── types/               # TypeScript Types
│   │   ├── product.ts
│   │   ├── user.ts
│   │   └── tenant.ts
│   │
│   ├── App.tsx
│   └── index.tsx
│
├── public/
└── package.json
```

---

## Backend Structure (Laravel)

```
ecommerce-api/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── TenantController.php
│   │   │   │   ├── ProductController.php
│   │   │   │   ├── CartController.php
│   │   │   │   ├── OrderController.php
│   │   │   │   └── AuthController.php
│   │   │   └── Admin/
│   │   │       └── DashboardController.php
│   │   │
│   │   ├── Middleware/
│   │   │   ├── TenantMiddleware.php
│   │   │   └── EnsureTenantIsActive.php
│   │   │
│   │   └── Requests/
│   │       ├── StoreProductRequest.php
│   │       └── UpdateProductRequest.php
│   │
│   ├── Models/
│   │   ├── Tenant.php
│   │   ├── Product.php
│   │   ├── Category.php
│   │   ├── Cart.php
│   │   ├── CartItem.php
│   │   ├── Order.php
│   │   ├── OrderItem.php
│   │   └── User.php
│   │
│   ├── Services/
│   │   ├── TenantService.php
│   │   ├── ProductService.php
│   │   ├── AIService.php
│   │   └── PaymentService.php
│   │
│   ├── Traits/
│   │   └── TenantScoped.php
│   │
│   └── Exceptions/
│       └── TenantNotFoundException.php
│
├── database/
│   ├── migrations/
│   │   ├── 2024_01_01_000001_create_tenants_table.php
│   │   ├── 2024_01_01_000002_create_users_table.php
│   │   ├── 2024_01_01_000003_create_categories_table.php
│   │   ├── 2024_01_01_000004_create_products_table.php
│   │   ├── 2024_01_01_000005_create_carts_table.php
│   │   ├── 2024_01_01_000006_create_cart_items_table.php
│   │   ├── 2024_01_01_000007_create_orders_table.php
│   │   └── 2024_01_01_000008_create_order_items_table.php
│   │
│   └── seeders/
│       ├── TenantSeeder.php
│       └── ProductSeeder.php
│
├── routes/
│   ├── api.php
│   └── web.php
│
└── config/
    └── tenant.php
```

---

## Database Schema

### tenants table
```sql
- id (bigint, primary key)
- name (string)
- subdomain (string, unique)
- domain (string, nullable, unique)
- sector_type (enum: fashion, electronics, food, books, custom)
- plan (enum: basic, pro, enterprise)
- status (enum: active, suspended, trial)
- settings (json)
- created_at (timestamp)
- updated_at (timestamp)
```

### users table
```sql
- id (bigint, primary key)
- tenant_id (bigint, foreign key -> tenants.id)
- name (string)
- email (string, unique per tenant)
- password (string, hashed)
- role (enum: admin, customer)
- created_at (timestamp)
- updated_at (timestamp)
```

### categories table
```sql
- id (bigint, primary key)
- tenant_id (bigint, foreign key -> tenants.id)
- name (string)
- slug (string)
- parent_id (bigint, nullable, foreign key -> categories.id)
- sector_type (string)
- icon (string, nullable)
- custom_fields (json, nullable)
- created_at (timestamp)
- updated_at (timestamp)
```

### products table
```sql
- id (bigint, primary key)
- tenant_id (bigint, foreign key -> tenants.id)
- category_id (bigint, foreign key -> categories.id)
- name (string)
- slug (string)
- description (text, nullable)
- price (decimal 10,2)
- stock (integer, default 0)
- images (json)
- custom_fields (json, nullable)
- status (enum: active, inactive, out_of_stock)
- created_at (timestamp)
- updated_at (timestamp)
```

### carts table
```sql
- id (bigint, primary key)
- tenant_id (bigint, foreign key -> tenants.id)
- user_id (bigint, foreign key -> users.id)
- total (decimal 10,2, default 0)
- created_at (timestamp)
- updated_at (timestamp)
```

### cart_items table
```sql
- id (bigint, primary key)
- cart_id (bigint, foreign key -> carts.id)
- product_id (bigint, foreign key -> products.id)
- quantity (integer)
- price (decimal 10,2)
- created_at (timestamp)
- updated_at (timestamp)
```

### orders table
```sql
- id (bigint, primary key)
- tenant_id (bigint, foreign key -> tenants.id)
- user_id (bigint, foreign key -> users.id)
- order_number (string, unique)
- total (decimal 10,2)
- status (enum: pending, processing, shipped, delivered, cancelled)
- payment_status (enum: pending, paid, failed, refunded)
- shipping_address (json)
- created_at (timestamp)
- updated_at (timestamp)
```

### order_items table
```sql
- id (bigint, primary key)
- order_id (bigint, foreign key -> orders.id)
- product_id (bigint, foreign key -> products.id)
- quantity (integer)
- price (decimal 10,2)
- created_at (timestamp)
- updated_at (timestamp)
```

---

## Multi-Tenancy Strategy

### Tenant Detection Methods:
1. **Subdomain-based** (الأساسي)
   - `tenant1.example.com` → Tenant ID: tenant1
   - `tenant2.example.com` → Tenant ID: tenant2

2. **Header-based** (للـ API)
   - `X-Tenant-ID: tenant1`

3. **Domain-based** (للدومينات المخصصة)
   - `custom-domain.com` → Tenant ID من Database

### Data Isolation:
- كل جدول يحتوي على `tenant_id`
- Global Scope يطبق Tenant Filter تلقائياً
- Middleware يتحقق من Tenant قبل كل Request

---

## API Endpoints Structure

### Public Endpoints (لا تحتاج Authentication)
```
GET  /api/tenants/{subdomain}          # Get tenant info
GET  /api/products                     # List products (filtered by tenant)
GET  /api/products/{id}                # Get product details
POST /api/auth/register               # Register
POST /api/auth/login                  # Login
```

### Protected Endpoints (تحتاج Authentication)
```
# Cart
GET    /api/cart                      # Get user cart
POST   /api/cart                      # Add to cart
PUT    /api/cart/{id}                 # Update cart item
DELETE /api/cart/{id}                 # Remove from cart

# Orders
GET    /api/orders                    # Get user orders
POST   /api/orders                    # Create order
GET    /api/orders/{id}               # Get order details

# User
GET    /api/user                      # Get user profile
PUT    /api/user                      # Update user profile
```

### Admin Endpoints (تحتاج Admin Role)
```
# Products
GET    /api/admin/products            # List all products
POST   /api/admin/products            # Create product
PUT    /api/admin/products/{id}      # Update product
DELETE /api/admin/products/{id}       # Delete product

# Orders
GET    /api/admin/orders              # List all orders
PUT    /api/admin/orders/{id}         # Update order status

# Dashboard
GET    /api/admin/dashboard           # Get dashboard stats
```

---

## AI Integration Points

1. **Product Recommendations**
   - Endpoint: `GET /api/recommendations`
   - Uses: User history, similar users, AI analysis

2. **AI Chatbot**
   - Endpoint: `POST /api/chatbot`
   - Uses: OpenAI GPT-4, Tenant context, Product data

3. **Visual Search** (Future)
   - Endpoint: `POST /api/search/visual`
   - Uses: OpenAI Vision API

---

## Security Considerations

1. **Tenant Isolation**
   - كل Query يجب أن يحتوي على `tenant_id`
   - Middleware يتحقق من Tenant قبل كل Request
   - Global Scopes تطبق Tenant Filter تلقائياً

2. **Authentication**
   - Laravel Sanctum للـ API Authentication
   - Tokens مرتبطة بـ User و Tenant

3. **Authorization**
   - Role-based access control
   - Admin vs Customer permissions

4. **Data Validation**
   - Request Validation في كل Endpoint
   - SQL Injection protection (Eloquent ORM)
   - XSS Protection

---

## Performance Optimization

1. **Database**
   - Indexes على `tenant_id` في كل جدول
   - Composite indexes للـ Queries الشائعة
   - Query optimization

2. **Caching**
   - Redis للـ Caching
   - Cache tenant data
   - Cache product lists

3. **Frontend**
   - Code splitting
   - Lazy loading
   - Image optimization

---

## Deployment Architecture

```
Frontend (Vercel/Netlify)
    ↓
API Gateway
    ↓
Backend (Railway/DigitalOcean)
    ↓
Database (Managed MySQL/PostgreSQL)
    ↓
Redis (Caching)
```

---

## ملاحظات مهمة

1. **كل Query يجب أن يكون Tenant-scoped**
2. **لا تثق في User Input - Validate دائماً**
3. **استخدمي Transactions للعمليات المعقدة**
4. **Log كل شيء مهم**
5. **Error Handling شامل**

---

*آخر تحديث: [تاريخ اليوم]*
*الإصدار: 1.0*

