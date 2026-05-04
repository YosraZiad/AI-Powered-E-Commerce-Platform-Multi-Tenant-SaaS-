import { createContext, useContext, useEffect, useMemo, useState } from "react";
import api from "../services/api";

const STORAGE_KEYS = {
  token: "ai_ecom_api_token",
  user: "ai_ecom_user",
  tenantSubdomain: "ai_ecom_tenant_subdomain",
};

const AuthContext = createContext(null);

function safeParse(value) {
  if (!value) {
    return null;
  }

  try {
    return JSON.parse(value);
  } catch {
    return null;
  }
}

export function AuthProvider({ children }) {
  const [token, setToken] = useState(
    localStorage.getItem(STORAGE_KEYS.token) || "",
  );
  const [user, setUser] = useState(
    safeParse(localStorage.getItem(STORAGE_KEYS.user)) || null,
  );
  const [loading, setLoading] = useState(Boolean(token));

  const isAuthenticated = Boolean(token);

  useEffect(() => {
    if (!token) {
      setLoading(false);
      return;
    }

    let cancelled = false;

    const fetchMe = async () => {
      try {
        const response = await api.get("/auth/me");
        const nextUser = response?.data?.data?.user ?? null;

        if (!cancelled) {
          setUser(nextUser);
          localStorage.setItem(STORAGE_KEYS.user, JSON.stringify(nextUser));
        }
      } catch {
        if (!cancelled) {
          localStorage.removeItem(STORAGE_KEYS.token);
          localStorage.removeItem(STORAGE_KEYS.user);
          setToken("");
          setUser(null);
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    };

    fetchMe();

    return () => {
      cancelled = true;
    };
  }, [token]);

  const register = async (payload) => {
    const response = await api.post("/auth/register", payload);
    const authData = response?.data?.data ?? {};
    const nextToken = authData?.token || "";
    const nextUser = authData?.user || null;
    const tenantSubdomain = response?.data?.tenant?.subdomain;

    if (tenantSubdomain) {
      localStorage.setItem(STORAGE_KEYS.tenantSubdomain, tenantSubdomain);
    }

    if (nextToken) {
      localStorage.setItem(STORAGE_KEYS.token, nextToken);
      setToken(nextToken);
    }

    if (nextUser) {
      localStorage.setItem(STORAGE_KEYS.user, JSON.stringify(nextUser));
      setUser(nextUser);
    }

    return response?.data;
  };

  const login = async (payload) => {
    const response = await api.post("/auth/login", payload);
    const authData = response?.data?.data ?? {};
    const nextToken = authData?.token || "";
    const nextUser = authData?.user || null;
    const tenantSubdomain = response?.data?.tenant?.subdomain;

    if (tenantSubdomain) {
      localStorage.setItem(STORAGE_KEYS.tenantSubdomain, tenantSubdomain);
    }

    if (nextToken) {
      localStorage.setItem(STORAGE_KEYS.token, nextToken);
      setToken(nextToken);
    }

    if (nextUser) {
      localStorage.setItem(STORAGE_KEYS.user, JSON.stringify(nextUser));
      setUser(nextUser);
    }

    return response?.data;
  };

  const logout = async () => {
    try {
      if (token) {
        await api.post("/auth/logout");
      }
    } finally {
      localStorage.removeItem(STORAGE_KEYS.token);
      localStorage.removeItem(STORAGE_KEYS.user);
      setToken("");
      setUser(null);
    }
  };

  const value = useMemo(
    () => ({
      loading,
      token,
      user,
      isAuthenticated,
      register,
      login,
      logout,
    }),
    [loading, token, user, isAuthenticated],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);

  if (!context) {
    throw new Error("useAuth must be used within AuthProvider");
  }

  return context;
}
