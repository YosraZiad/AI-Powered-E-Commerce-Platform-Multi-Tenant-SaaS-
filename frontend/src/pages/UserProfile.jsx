import { useAuth } from "../contexts/AuthContext";
import { Link } from "react-router-dom";

function UserProfile() {
  const { user, logout } = useAuth();

  if (!user) {
    return <div className="p-6">Loading profile...</div>;
  }

  return (
    <div className="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <h1 className="text-2xl font-semibold text-slate-900">
        Welcome, {user.name}
      </h1>
      <p className="mt-2 text-slate-700">Email: {user.email}</p>
      <p className="mt-1 text-slate-700">Role: {user.role}</p>

      <Link to="/checkout" className="mt-4 inline-block text-sm text-sky-700">
        Go to checkout
      </Link>

      <button
        onClick={logout}
        className="mt-6 rounded-xl bg-slate-900 px-4 py-2 text-white"
      >
        Logout
      </button>
    </div>
  );
}

export default UserProfile;
