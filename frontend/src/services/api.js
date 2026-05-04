import axios from "axios";

const STORAGE_KEYS = {
  tenantSubdomain: "ai_ecom_tenant_subdomain",
  token: "ai_ecom_api_token",
};

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || "/api",
  withCredentials: true,
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(STORAGE_KEYS.token);
  const tenantSubdomain =
    localStorage.getItem(STORAGE_KEYS.tenantSubdomain) ||
    import.meta.env.VITE_DEFAULT_TENANT ||
    "tenant-a";

  config.headers = config.headers || {};
  config.headers["X-Tenant-Subdomain"] = tenantSubdomain;

  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  return config;
});

export default api;
