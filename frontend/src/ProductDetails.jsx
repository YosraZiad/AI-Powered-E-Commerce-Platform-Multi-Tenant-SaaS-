import { useEffect, useState } from "react";
import { useParams, Link } from "react-router-dom";
import api from "./services/api";

export default function ProductDetails() {
  const { id } = useParams();
  const [product, setProduct] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    setLoading(true);
    setError("");
    api
      .get(`/products/${id}`)
      .then((response) => {
        setProduct(response?.data?.data ?? null);
        setLoading(false);
      })
      .catch(() => {
        setError("تعذر تحميل بيانات المنتج");
        setLoading(false);
      });
  }, [id]);

  if (loading) return <div className="p-8 text-center">جاري التحميل...</div>;
  if (error)
    return <div className="p-8 text-center text-rose-600">{error}</div>;
  if (!product) return <div className="p-8 text-center">المنتج غير موجود</div>;

  return (
    <div className="max-w-2xl mx-auto p-8 bg-white rounded-2xl shadow">
      <Link to="/" className="text-sky-600 hover:underline">
        &larr; العودة للمتجر
      </Link>
      <h1 className="mt-4 mb-2 text-2xl font-bold">{product.name}</h1>
      <p className="mb-2 text-slate-700">
        {product.description || "لا يوجد وصف"}
      </p>
      <div className="mb-2">
        السعر: <span className="font-semibold">{product.price}</span>
      </div>
      <div className="mb-2">
        المخزون: <span className="font-semibold">{product.stock}</span>
      </div>
      {product.images?.length > 0 && (
        <img
          src={product.images[0]}
          alt={product.name}
          className="mt-4 rounded-xl max-h-64 object-contain mx-auto"
        />
      )}
      <div className="mt-6">
        <span className="inline-block rounded bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">
          التصنيف: {product.category?.name || "غير مصنف"}
        </span>
      </div>
    </div>
  );
}
