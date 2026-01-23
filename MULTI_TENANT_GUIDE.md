# دليل Multi-Tenancy للمشاريع الاحترافية

## ما هو Multi-Tenancy؟

Multi-tenancy هو نمط معماري يسمح لعدة عملاء (tenants) باستخدام نفس التطبيق مع عزل كامل للبيانات والصلاحيات. كل tenant له بياناته الخاصة وإعداداته الخاصة.

## لماذا Multi-Tenancy مهم للشركات الكبيرة؟

1. **Scalability** - خدمة آلاف العملاء من نفس البنية التحتية
2. **Cost Efficiency** - تقليل التكاليف التشغيلية
3. **Maintenance** - صيانة نسخة واحدة بدلاً من عدة نسخ
4. **Enterprise Feature** - يظهر فهمك للبنى المعمارية المتقدمة

---

## استراتيجية Multi-Tenancy

### النماذج المختلفة:

#### 1. Database per Tenant
- كل tenant له قاعدة بيانات منفصلة
- **مميزات:** عزل كامل، أمان عالي
- **عيوب:** تكلفة عالية، صعوبة الصيانة

#### 2. Shared Database, Separate Schema
- قاعدة بيانات واحدة، schemas منفصلة
- **مميزات:** توازن جيد بين الأداء والعزل
- **عيوب:** يحتاج إدارة دقيقة

#### 3. Shared Database, Shared Schema (موصى به)
- قاعدة بيانات واحدة مع عمود `tenant_id`
- **مميزات:** فعال من حيث التكلفة، سهل الصيانة
- **عيوب:** يحتاج فلاتر دقيقة

---

## تطبيق Multi-Tenancy على المشاريع

### المشروع 1: AI-Powered E-Commerce Platform

#### البنية المعمارية:
```
┌─────────────────────────────────────┐
│         Application Layer           │
│  ┌──────────┐    ┌──────────┐     │
│  │ Tenant 1 │    │ Tenant 2 │     │
│  └──────────┘    └──────────┘     │
└─────────────────────────────────────┘
           │              │
           ▼              ▼
┌─────────────────────────────────────┐
│      Multi-Tenant Middleware         │
│  (Tenant Detection & Isolation)      │
└─────────────────────────────────────┘
           │              │
           ▼              ▼
┌─────────────────────────────────────┐
│      Shared Database                 │
│  (with tenant_id column)            │
└─────────────────────────────────────┘
```

#### التنفيذ:

**1. Laravel Backend - Middleware:**
```php
// app/Http/Middleware/TenantMiddleware.php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class TenantMiddleware
{
    public function handle($request, Closure $next)
    {
        // تحديد Tenant من Subdomain أو Header
        $tenantId = $this->resolveTenant($request);
        
        // تعيين Tenant للـ Request
        app()->instance('tenant', $tenantId);
        
        // تطبيق Scope على جميع Queries
        $this->setTenantScope($tenantId);
        
        return $next($request);
    }
    
    private function resolveTenant($request)
    {
        // من Subdomain: tenant1.example.com
        $subdomain = explode('.', $request->getHost())[0];
        
        // أو من Header: X-Tenant-ID
        return $request->header('X-Tenant-ID') ?? $subdomain;
    }
    
    private function setTenantScope($tenantId)
    {
        // تطبيق Global Scope على جميع Models
        \App\Models\Product::addGlobalScope('tenant', function ($query) use ($tenantId) {
            $query->where('tenant_id', $tenantId);
        });
    }
}
```

**2. Laravel Model - Global Scope:**
```php
// app/Models/Product.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Product extends Model
{
    protected $fillable = ['name', 'price', 'tenant_id'];
    
    protected static function booted()
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $tenantId = app('tenant');
            if ($tenantId) {
                $builder->where('tenant_id', $tenantId);
            }
        });
        
        // إضافة tenant_id تلقائياً عند الإنشاء
        static::creating(function ($product) {
            $product->tenant_id = app('tenant');
        });
    }
}
```

**3. React Frontend - Tenant Context:**
```typescript
// src/contexts/TenantContext.tsx
import React, { createContext, useContext, useEffect, useState } from 'react';
import axios from 'axios';

interface TenantContextType {
  tenantId: string | null;
  tenantData: any;
  setTenant: (id: string) => void;
}

const TenantContext = createContext<TenantContextType | undefined>(undefined);

export const TenantProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [tenantId, setTenantId] = useState<string | null>(null);
  const [tenantData, setTenantData] = useState<any>(null);

  useEffect(() => {
    // تحديد Tenant من Subdomain
    const subdomain = window.location.hostname.split('.')[0];
    if (subdomain && subdomain !== 'www' && subdomain !== 'localhost') {
      setTenantId(subdomain);
      loadTenantData(subdomain);
    }
  }, []);

  const loadTenantData = async (id: string) => {
    try {
      const response = await axios.get(`/api/tenants/${id}`);
      setTenantData(response.data);
      
      // إضافة Tenant ID لجميع Requests
      axios.defaults.headers.common['X-Tenant-ID'] = id;
    } catch (error) {
      console.error('Failed to load tenant data:', error);
    }
  };

  const setTenant = (id: string) => {
    setTenantId(id);
    loadTenantData(id);
  };

  return (
    <TenantContext.Provider value={{ tenantId, tenantData, setTenant }}>
      {children}
    </TenantContext.Provider>
  );
};

export const useTenant = () => {
  const context = useContext(TenantContext);
  if (!context) {
    throw new Error('useTenant must be used within TenantProvider');
  }
  return context;
};
```

**4. React - Axios Interceptor:**
```typescript
// src/utils/axios.ts
import axios from 'axios';
import { useTenant } from '../contexts/TenantContext';

const api = axios.create({
  baseURL: process.env.REACT_APP_API_URL,
});

// إضافة Tenant ID لجميع Requests
api.interceptors.request.use((config) => {
  const tenantId = localStorage.getItem('tenant_id') || 
                   window.location.hostname.split('.')[0];
  
  if (tenantId && tenantId !== 'localhost' && tenantId !== 'www') {
    config.headers['X-Tenant-ID'] = tenantId;
  }
  
  return config;
});

export default api;
```

---

### المشروع 2: Real-Time Collaboration Platform

#### Multi-Tenancy للـ Real-Time:

**1. Socket.io - Tenant Isolation:**
```javascript
// server.js
const io = require('socket.io')(server);

io.use((socket, next) => {
  // تحديد Tenant من Handshake
  const tenantId = socket.handshake.headers['x-tenant-id'] || 
                   socket.handshake.query.tenant;
  
  if (!tenantId) {
    return next(new Error('Tenant ID required'));
  }
  
  socket.tenantId = tenantId;
  next();
});

io.on('connection', (socket) => {
  const tenantId = socket.tenantId;
  
  socket.on('join-room', (roomId) => {
    // عزل Rooms حسب Tenant
    const tenantRoom = `${tenantId}:${roomId}`;
    socket.join(tenantRoom);
    
    socket.to(tenantRoom).emit('user-joined', socket.id);
  });
  
  socket.on('text-change', (data) => {
    const tenantRoom = `${tenantId}:${data.roomId}`;
    socket.to(tenantRoom).emit('text-update', data);
  });
});
```

**2. MongoDB - Tenant Scoping:**
```javascript
// models/Document.js
const mongoose = require('mongoose');

const documentSchema = new mongoose.Schema({
  title: String,
  content: String,
  tenantId: { type: String, required: true, index: true },
  roomId: String,
  // ...
});

// Middleware لإضافة tenant_id تلقائياً
documentSchema.pre('save', function(next) {
  if (!this.tenantId) {
    this.tenantId = this.constructor.getTenantId();
  }
  next();
});

// Static method للحصول على Tenant ID
documentSchema.statics.getTenantId = function() {
  return global.currentTenantId;
};

// Query Helper للـ Tenant Scoping
documentSchema.query.byTenant = function(tenantId) {
  return this.where({ tenantId });
};

module.exports = mongoose.model('Document', documentSchema);
```

---

### المشروع 3: Healthcare Analytics Dashboard

#### Multi-Tenancy للـ Healthcare (أهمية عالية):

```typescript
// Backend - Tenant Isolation للبيانات الحساسة
class HealthcareService {
  async getPatientData(patientId: string) {
    const tenantId = this.getCurrentTenant();
    
    // التأكد من أن البيانات تخص نفس Tenant
    const patient = await Patient.findOne({
      _id: patientId,
      tenantId: tenantId, // عزل صارم
      isActive: true
    });
    
    if (!patient) {
      throw new Error('Patient not found or access denied');
    }
    
    return patient;
  }
  
  // Data Aggregation مع Tenant Filter
  async getAnalytics(startDate: Date, endDate: Date) {
    const tenantId = this.getCurrentTenant();
    
    return await Patient.aggregate([
      {
        $match: {
          tenantId: tenantId,
          createdAt: { $gte: startDate, $lte: endDate }
        }
      },
      {
        $group: {
          _id: '$department',
          totalPatients: { $sum: 1 },
          averageAge: { $avg: '$age' }
        }
      }
    ]);
  }
}
```

---

## أفضل الممارسات

### 1. Tenant Detection Strategies

**أ) Subdomain-based:**
```
tenant1.example.com → Tenant ID: tenant1
tenant2.example.com → Tenant ID: tenant2
```

**ب) Path-based:**
```
example.com/tenant1/dashboard
example.com/tenant2/dashboard
```

**ج) Header-based:**
```http
X-Tenant-ID: tenant1
```

### 2. Security Considerations

```php
// Laravel - التأكد من Tenant Isolation
class ProductController extends Controller
{
    public function update(Request $request, $id)
    {
        $tenantId = app('tenant');
        
        $product = Product::where('id', $id)
            ->where('tenant_id', $tenantId) // عزل صارم
            ->firstOrFail();
        
        // التأكد من أن المستخدم يملك الصلاحية
        if ($product->tenant_id !== $tenantId) {
            abort(403, 'Unauthorized');
        }
        
        $product->update($request->all());
        
        return response()->json($product);
    }
}
```

### 3. Performance Optimization

```php
// إضافة Index على tenant_id
Schema::table('products', function (Blueprint $table) {
    $table->index('tenant_id');
});

// Caching per Tenant
Cache::tags(['tenant:' . $tenantId])->put('products', $products);
```

### 4. Database Migrations

```php
// Laravel Migration
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->string('tenant_id')->index(); // مهم جداً
    $table->string('name');
    $table->decimal('price');
    $table->timestamps();
    
    // Composite Index
    $table->index(['tenant_id', 'created_at']);
});
```

---

## Checklist للتطبيق

- [ ] إضافة `tenant_id` لجميع الجداول
- [ ] إنشاء Middleware للـ Tenant Detection
- [ ] تطبيق Global Scopes على جميع Models
- [ ] إضافة Tenant Context في Frontend
- [ ] تأمين جميع API Endpoints
- [ ] إضافة Tests للـ Multi-Tenancy
- [ ] توثيق Tenant Onboarding Process
- [ ] إضافة Tenant Management Dashboard

---

## أمثلة على Tenant Management

### Tenant Onboarding API:
```php
// app/Http/Controllers/TenantController.php
class TenantController extends Controller
{
    public function create(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'subdomain' => 'required|unique:tenants,subdomain',
            'email' => 'required|email',
        ]);
        
        $tenant = Tenant::create([
            'name' => $validated['name'],
            'subdomain' => $validated['subdomain'],
            'email' => $validated['email'],
            'status' => 'active',
        ]);
        
        // إنشاء Admin User للـ Tenant
        $admin = User::create([
            'name' => 'Admin',
            'email' => $validated['email'],
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);
        
        return response()->json($tenant, 201);
    }
}
```

---

## الخلاصة

Multi-tenancy يضيف قيمة كبيرة للمشاريع:
- ✅ يظهر فهمك للبنى المعمارية المتقدمة
- ✅ يجذب الشركات الكبيرة التي تحتاج SaaS Solutions
- ✅ يظهر قدرتك على بناء Scalable Applications
- ✅ يضيف مستوى أمان إضافي

**ابدئي بتطبيق Multi-tenancy على مشروع واحد أولاً، ثم طبقي نفس المبادئ على باقي المشاريع.**

