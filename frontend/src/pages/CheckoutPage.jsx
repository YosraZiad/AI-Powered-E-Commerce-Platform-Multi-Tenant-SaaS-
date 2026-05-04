import { useState } from "react";
import api from "../services/api";

function CheckoutPage() {
  const [shipping, setShipping] = useState({
    country: "",
    city: "",
    street: "",
  });
  const [orderResult, setOrderResult] = useState(null);
  const [paymentResult, setPaymentResult] = useState(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  const handleCheckout = async (event) => {
    event.preventDefault();
    setError("");
    setLoading(true);

    try {
      const checkoutResponse = await api.post("/orders/checkout", {
        shipping_address: shipping,
      });

      const order = checkoutResponse?.data?.data;
      setOrderResult(order);

      const paymentResponse = await api.post("/payments/intent", {
        order_id: order?.id,
        amount: Number(order?.total || 0),
        currency: "usd",
      });

      setPaymentResult(paymentResponse?.data?.data || null);
    } catch (requestError) {
      setError(
        requestError?.response?.data?.message ||
          "Checkout failed. Please review your cart and try again.",
      );
    } finally {
      setLoading(false);
    }
  };

  const handleConfirmPayment = async () => {
    if (!paymentResult?.payment_intent_id) {
      return;
    }

    setLoading(true);
    setError("");

    try {
      const confirmResponse = await api.post("/payments/confirm", {
        payment_intent_id: paymentResult.payment_intent_id,
        order_id: orderResult?.id,
      });

      setPaymentResult((current) => ({
        ...current,
        ...confirmResponse?.data?.data,
      }));
    } catch (requestError) {
      setError(
        requestError?.response?.data?.message || "Payment confirmation failed.",
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <section className="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <h1 className="text-2xl font-semibold text-slate-900">Checkout</h1>
      <p className="mt-1 text-sm text-slate-600">
        Create order then complete payment.
      </p>

      <form className="mt-5 space-y-3" onSubmit={handleCheckout}>
        <input
          placeholder="Country"
          value={shipping.country}
          onChange={(event) =>
            setShipping((prev) => ({ ...prev, country: event.target.value }))
          }
          className="w-full rounded-xl border border-slate-300 px-3 py-2"
        />
        <input
          placeholder="City"
          value={shipping.city}
          onChange={(event) =>
            setShipping((prev) => ({ ...prev, city: event.target.value }))
          }
          className="w-full rounded-xl border border-slate-300 px-3 py-2"
        />
        <input
          placeholder="Street"
          value={shipping.street}
          onChange={(event) =>
            setShipping((prev) => ({ ...prev, street: event.target.value }))
          }
          className="w-full rounded-xl border border-slate-300 px-3 py-2"
        />

        <button
          type="submit"
          disabled={loading}
          className="rounded-xl bg-slate-900 px-4 py-2 text-white disabled:opacity-60"
        >
          {loading ? "Processing..." : "Create Order & Payment Intent"}
        </button>
      </form>

      {error ? <p className="mt-4 text-sm text-rose-600">{error}</p> : null}

      {orderResult ? (
        <div className="mt-5 rounded-xl bg-slate-100 p-4 text-sm text-slate-700">
          <p>Order: {orderResult.order_number}</p>
          <p>Total: ${Number(orderResult.total || 0).toFixed(2)}</p>
          <p>Status: {orderResult.status}</p>
          <p>Payment: {orderResult.payment_status}</p>
        </div>
      ) : null}

      {paymentResult ? (
        <div className="mt-4 rounded-xl border border-slate-200 p-4">
          <p className="text-sm text-slate-700">
            Intent: {paymentResult.payment_intent_id}
          </p>
          <p className="text-sm text-slate-700">Mode: {paymentResult.mode}</p>
          <p className="text-sm text-slate-700">
            Status: {paymentResult.status || "pending"}
          </p>

          <button
            onClick={handleConfirmPayment}
            disabled={loading || paymentResult.status === "succeeded"}
            className="mt-3 rounded-xl bg-emerald-600 px-4 py-2 text-white disabled:opacity-60"
          >
            Confirm Payment
          </button>
        </div>
      ) : null}
    </section>
  );
}

export default CheckoutPage;
