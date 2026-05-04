import React, { useEffect, useState } from "react";
import api from "../services/api";

const ProductList = () => {
  const [products, setProducts] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  useEffect(() => {
    setLoading(true);
    api
      .get("/products")
      .then((res) => {
        const payload = Array.isArray(res.data)
          ? res.data
          : (res.data?.data ?? []);
        setProducts(payload);
        setError(null);
      })
      .catch((err) => {
        setError("فشل في جلب المنتجات");
      })
      .finally(() => setLoading(false));
  }, []);

  if (loading) return <div>جاري التحميل...</div>;
  if (error) return <div>{error}</div>;

  return (
    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
      {products.map((product) => (
        <div key={product.id} className="border rounded p-4 shadow">
          <img
            src={product.image_url}
            alt={product.name}
            className="h-40 w-full object-cover mb-2"
          />
          <h2 className="font-bold text-lg mb-1">{product.name}</h2>
          <p className="text-gray-600 mb-2">{product.price} ج.م</p>
          <a
            href={`/product/${product.id}`}
            className="text-blue-500 hover:underline"
          >
            عرض التفاصيل
          </a>
        </div>
      ))}
    </div>
  );
};

export default ProductList;
