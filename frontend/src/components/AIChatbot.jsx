import { useState } from "react";
import api from "../services/api";

function AIChatbot() {
  const [messages, setMessages] = useState([
    {
      role: "assistant",
      content:
        "Hi, I can help you pick products. Tell me your budget or category.",
    },
  ]);
  const [draft, setDraft] = useState("");
  const [loading, setLoading] = useState(false);

  const sendMessage = async (event) => {
    event.preventDefault();
    const text = draft.trim();
    if (!text || loading) {
      return;
    }

    const nextMessages = [...messages, { role: "user", content: text }];
    setMessages(nextMessages);
    setDraft("");
    setLoading(true);

    try {
      const response = await api.post("/ai/chat", {
        message: text,
        history: nextMessages.slice(-10),
      });

      const reply =
        response?.data?.data?.reply ||
        "I could not generate a reply right now.";

      setMessages((current) => [
        ...current,
        { role: "assistant", content: reply },
      ]);
    } catch {
      setMessages((current) => [
        ...current,
        {
          role: "assistant",
          content:
            "I am temporarily unavailable. Please try again in a moment.",
        },
      ]);
    } finally {
      setLoading(false);
    }
  };

  return (
    <section className="mt-10 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <h2 className="text-xl font-semibold text-slate-900">Shopping Chatbot</h2>
      <p className="text-sm text-slate-600">
        Ask for recommendations, budget options, and comparisons.
      </p>

      <div className="mt-4 max-h-72 space-y-2 overflow-y-auto rounded-xl border border-slate-200 p-3">
        {messages.map((message, index) => (
          <div
            key={`${message.role}-${index}`}
            className={`rounded-xl px-3 py-2 text-sm ${message.role === "assistant" ? "bg-slate-100 text-slate-800" : "bg-sky-100 text-sky-900"}`}
          >
            {message.content}
          </div>
        ))}
      </div>

      <form onSubmit={sendMessage} className="mt-3 flex gap-2">
        <input
          value={draft}
          onChange={(event) => setDraft(event.target.value)}
          placeholder="Example: recommend a budget phone"
          className="w-full rounded-xl border border-slate-300 px-3 py-2"
        />
        <button
          type="submit"
          disabled={loading}
          className="rounded-xl bg-slate-900 px-4 py-2 text-white disabled:opacity-60"
        >
          {loading ? "..." : "Send"}
        </button>
      </form>
    </section>
  );
}

export default AIChatbot;
