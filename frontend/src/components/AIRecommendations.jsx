import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";

function AIRecommendations() {
  const [items, setItems] = useState([]);
  const [note, setNote] = useState("");
  const [query, setQuery] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  const loadRecommendations = async (search = "") => {
    setLoading(true);
    setError("");

    try {
      const response = await api.get("/ai/recommendations", {
        params: {
          query: search || undefined,
          limit: 6,
        },
      });

      const payload = response?.data?.data ?? {};
      setItems(payload.products ?? []);
      setNote(payload.note ?? "");
    } catch (requestError) {
      setError(
        requestError?.response?.data?.message ||
          "Unable to load AI recommendations right now.",
      );
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadRecommendations();
  }, []);

  const handleSubmit = (event) => {
    event.preventDefault();
    loadRecommendations(query.trim());
  };

  return (
    <section className="mt-10 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
        <div>
          <h2 className="text-xl font-semibold text-slate-900">
            AI Recommendations
          </h2>
          <p className="text-sm text-slate-600">
            Suggestions based on demand and relevance.
          </p>
        </div>

        <form onSubmit={handleSubmit} className="flex w-full max-w-md gap-2">
          <input
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder="Try: phone, shoes, budget"
            className="w-full rounded-xl border border-slate-300 px-3 py-2"
          />
          <button
            type="submit"
            className="rounded-xl bg-slate-900 px-4 py-2 text-white"
          >
            Search
          </button>
        </form>
      </div>

      {loading ? <p className="mt-4">Loading recommendations...</p> : null}
      {error ? <p className="mt-4 text-rose-600">{error}</p> : null}
      {note ? (
        <p className="mt-4 rounded-xl bg-slate-100 px-3 py-2 text-sm text-slate-700">
          {note}
        </p>
      ) : null}

      <div className="mt-5 grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
        {items.map((product) => (
          <article
            key={product.id}
            className="rounded-xl border border-slate-200 p-4"
          >
            <h3 className="font-semibold text-slate-900">{product.name}</h3>
            <p className="mt-1 text-sm text-slate-600">
              {product.category || "General"}
            </p>
            <p className="mt-2 text-sm text-slate-700">
              ${Number(product.price || 0).toFixed(2)}
            </p>
            <Link
              to={`/product/${product.id}`}
              className="mt-3 inline-block text-sm text-sky-700"
            >
              View details
            </Link>
          </article>
        ))}
      </div>
    </section>
  );
}

export default AIRecommendations;
