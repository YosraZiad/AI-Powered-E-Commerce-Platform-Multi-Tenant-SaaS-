import React, { createContext, useContext, useState } from "react";

const TenantContext = createContext();
const TENANT_KEY = "ai_ecom_tenant_subdomain";

export const TenantProvider = ({ children }) => {
  const [tenantId, setTenantId] = useState(
    localStorage.getItem(TENANT_KEY) ||
      import.meta.env.VITE_DEFAULT_TENANT ||
      "tenant-a",
  );

  const changeTenant = (id) => {
    setTenantId(id);
    localStorage.setItem(TENANT_KEY, id);
  };

  return (
    <TenantContext.Provider value={{ tenantId, changeTenant }}>
      {children}
    </TenantContext.Provider>
  );
};

export const useTenant = () => useContext(TenantContext);
