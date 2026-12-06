import { useState } from "react";
import {
  CheckCircle2,
  Eye,
  EyeOff,
  KeyRound,
  Lock,
  ShieldCheck,
  UserCheck,
  AlertCircle,
} from "lucide-react";

const ADMIN_PASSWORD_ENDPOINT =
  "https://cc.rivotmotors.com/admin_change_password.php";

const PASSWORD_RULES = [
  {
    id: "length",
    label: "At least 8 characters",
    test: (pw) => pw.length >= 8,
  },
  {
    id: "upper",
    label: "One uppercase letter (A-Z)",
    test: (pw) => /[A-Z]/.test(pw),
  },
  {
    id: "lower",
    label: "One lowercase letter (a-z)",
    test: (pw) => /[a-z]/.test(pw),
  },
  {
    id: "number",
    label: "One number (0-9)",
    test: (pw) => /[0-9]/.test(pw),
  },
  {
    id: "special",
    label: "One special character (!@#$...)",
    test: (pw) => /[^A-Za-z0-9]/.test(pw),
  },
];

export default function Admin({ csrfToken, onCsrfTokenUpdate }) {
  const [step, setStep] = useState(1);
  const [username, setUsername] = useState("");
  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");

  const [showCurrentPassword, setShowCurrentPassword] = useState(false);
  const [showNewPassword, setShowNewPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  const policyValid = PASSWORD_RULES.every((rule) => rule.test(newPassword));
  const matchesConfirm =
    newPassword.length > 0 && newPassword === confirmPassword;
  const differsFromCurrent =
    newPassword.length > 0 && newPassword !== currentPassword;

  const resetForm = () => {
    setStep(1);
    setUsername("");
    setCurrentPassword("");
    setNewPassword("");
    setConfirmPassword("");
    setShowCurrentPassword(false);
    setShowNewPassword(false);
    setShowConfirmPassword(false);
  };

  const handleVerify = async (e) => {
    e.preventDefault();
    setError("");
    setSuccess("");

    if (!username.trim() || !currentPassword) {
      setError("Please enter both username and current password.");
      return;
    }

    setLoading(true);
    try {
      const res = await fetch(ADMIN_PASSWORD_ENDPOINT, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          ...(csrfToken ? { "X-CSRF-Token": csrfToken } : {}),
        },
        body: JSON.stringify({
          action: "verify",
          username: username.trim(),
          currentPassword,
          csrf_token: csrfToken || "",
        }),
      });

      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.success) {
        setError(data.message || "Invalid credentials.");
        return;
      }

      setStep(2);
    } catch (err) {
      setError("Network error while verifying credentials.");
    } finally {
      setLoading(false);
    }
  };

  const handleChangePassword = async (e) => {
    e.preventDefault();
    setError("");
    setSuccess("");

    if (!newPassword || !confirmPassword) {
      setError("Please enter and confirm your new password.");
      return;
    }

    if (!policyValid) {
      setError(
        "New password must be at least 8 characters and include uppercase, lowercase, a number, and a special character."
      );
      return;
    }

    if (!differsFromCurrent) {
      setError("New password must be different from the current password.");
      return;
    }

    if (!matchesConfirm) {
      setError("New password and confirm password do not match.");
      return;
    }

    setLoading(true);
    try {
      const res = await fetch(ADMIN_PASSWORD_ENDPOINT, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          ...(csrfToken ? { "X-CSRF-Token": csrfToken } : {}),
        },
        body: JSON.stringify({
          action: "change",
          username: username.trim(),
          currentPassword,
          newPassword,
          confirmPassword,
          csrf_token: csrfToken || "",
        }),
      });

      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.success) {
        setError(data.message || "Failed to change password.");
        return;
      }

      if (data.csrf_token && typeof onCsrfTokenUpdate === "function") {
        onCsrfTokenUpdate(data.csrf_token);
      }

      resetForm();
      setSuccess("Password changed successfully.");
    } catch (err) {
      setError("Network error while updating password.");
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="mx-auto w-full max-w-2xl px-2 py-4 sm:px-4">
      <div className="rounded-2xl border border-white/10 bg-[#0d0d0d] p-5 sm:p-7 shadow-2xl">
        {/* Header */}
        <div className="flex items-start gap-3.5 border-b border-white/10 pb-5">
          <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[#FF9913]/40 bg-[#FF9913]/15 text-[#FF9913]">
            <ShieldCheck size={22} />
          </div>
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-white tracking-tight">
              Admin – Change Password
            </h1>
            <p className="mt-1 text-sm text-white/80">
              Securely update your Command Center login password.
            </p>
          </div>
        </div>

        {/* Step Indicator */}
        <div className="mt-5">
          {step === 1 ? (
            <div className="inline-flex items-center gap-2.5 rounded-xl border border-[#FF9913]/60 bg-[#FF9913]/15 px-4 py-2 text-sm font-semibold text-[#FF9913]">
              <UserCheck size={17} />
              <span>Step 1: Verify Current</span>
            </div>
          ) : (
            <div className="inline-flex items-center gap-2.5 rounded-xl border border-[#FF9913]/60 bg-[#FF9913]/15 px-4 py-2 text-sm font-semibold text-[#FF9913]">
              <KeyRound size={17} />
              <span>Step 2: New Password</span>
            </div>
          )}
        </div>

        {/* Status Messages */}
        {error ? (
          <div
            role="alert"
            className="mt-5 flex items-center gap-2.5 rounded-xl border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm font-medium text-red-400"
          >
            <AlertCircle size={18} className="shrink-0" />
            <span>{error}</span>
          </div>
        ) : null}

        {success ? (
          <div
            role="status"
            className="mt-5 flex items-center gap-2.5 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-400"
          >
            <CheckCircle2 size={18} className="shrink-0" />
            <span>{success}</span>
          </div>
        ) : null}

        {/* Step 1: Verify Current Credentials */}
        {step === 1 ? (
          <form onSubmit={handleVerify} className="mt-6 space-y-4">
            <div>
              <label
                htmlFor="admin-username"
                className="mb-1.5 block text-sm font-semibold text-white"
              >
                Username
              </label>
              <input
                id="admin-username"
                type="text"
                autoComplete="username"
                value={username}
                onChange={(e) => setUsername(e.target.value)}
                placeholder="Enter admin username"
                className="w-full rounded-xl border border-white/15 bg-black px-4 py-3 text-base text-white placeholder-white/40 outline-none transition focus:border-[#FF9913]"
                required
              />
            </div>

            <div>
              <label
                htmlFor="admin-current-password"
                className="mb-1.5 block text-sm font-semibold text-white"
              >
                Current Password
              </label>
              <div className="relative">
                <input
                  id="admin-current-password"
                  type={showCurrentPassword ? "text" : "password"}
                  autoComplete="current-password"
                  value={currentPassword}
                  onChange={(e) => setCurrentPassword(e.target.value)}
                  placeholder="Enter current password"
                  className="w-full rounded-xl border border-white/15 bg-black px-4 py-3 pr-12 text-base text-white placeholder-white/40 outline-none transition focus:border-[#FF9913]"
                  required
                />
                <button
                  type="button"
                  onClick={() => setShowCurrentPassword((prev) => !prev)}
                  className="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-white/70 hover:text-[#FF9913]"
                  aria-label={
                    showCurrentPassword
                      ? "Hide current password"
                      : "Show current password"
                  }
                >
                  {showCurrentPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </div>
            </div>

            <button
              type="submit"
              disabled={loading}
              className="mt-2 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#FF9913] to-[#ffb64d] px-5 py-3 text-base font-bold text-black shadow-lg transition hover:brightness-105 disabled:cursor-not-allowed disabled:opacity-50"
            >
              <Lock size={18} />
              <span>{loading ? "Verifying..." : "Verify Password"}</span>
            </button>
          </form>
        ) : (
          /* Step 2: Enter New Password */
          <form onSubmit={handleChangePassword} className="mt-6 space-y-4">
            <div>
              <label
                htmlFor="admin-new-password"
                className="mb-1.5 block text-sm font-semibold text-white"
              >
                New Password
              </label>
              <div className="relative">
                <input
                  id="admin-new-password"
                  type={showNewPassword ? "text" : "password"}
                  autoComplete="new-password"
                  value={newPassword}
                  onChange={(e) => setNewPassword(e.target.value)}
                  placeholder="Enter new password"
                  className="w-full rounded-xl border border-white/15 bg-black px-4 py-3 pr-12 text-base text-white placeholder-white/40 outline-none transition focus:border-[#FF9913]"
                  required
                />
                <button
                  type="button"
                  onClick={() => setShowNewPassword((prev) => !prev)}
                  className="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-white/70 hover:text-[#FF9913]"
                  aria-label={
                    showNewPassword ? "Hide new password" : "Show new password"
                  }
                >
                  {showNewPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </div>
            </div>

            <div>
              <label
                htmlFor="admin-confirm-password"
                className="mb-1.5 block text-sm font-semibold text-white"
              >
                Confirm New Password
              </label>
              <div className="relative">
                <input
                  id="admin-confirm-password"
                  type={showConfirmPassword ? "text" : "password"}
                  autoComplete="new-password"
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  placeholder="Re-enter new password"
                  className="w-full rounded-xl border border-white/15 bg-black px-4 py-3 pr-12 text-base text-white placeholder-white/40 outline-none transition focus:border-[#FF9913]"
                  required
                />
                <button
                  type="button"
                  onClick={() => setShowConfirmPassword((prev) => !prev)}
                  className="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-white/70 hover:text-[#FF9913]"
                  aria-label={
                    showConfirmPassword
                      ? "Hide confirm password"
                      : "Show confirm password"
                  }
                >
                  {showConfirmPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </div>
            </div>

            {/* Password Policy Checklist */}
            <div className="rounded-xl border border-white/10 bg-black/70 p-4">
              <div className="mb-2 text-xs font-bold uppercase tracking-wider text-white/70">
                Password Requirements
              </div>
              <ul className="grid gap-1.5 sm:grid-cols-2 text-sm">
                {PASSWORD_RULES.map((rule) => {
                  const passed = rule.test(newPassword);
                  return (
                    <li
                      key={rule.id}
                      className={`flex items-center gap-2 ${
                        passed ? "text-emerald-400" : "text-white/60"
                      }`}
                    >
                      <CheckCircle2 size={15} className="shrink-0" />
                      <span>{rule.label}</span>
                    </li>
                  );
                })}
                <li
                  className={`flex items-center gap-2 ${
                    differsFromCurrent ? "text-emerald-400" : "text-white/60"
                  }`}
                >
                  <CheckCircle2 size={15} className="shrink-0" />
                  <span>Different from current password</span>
                </li>
                <li
                  className={`flex items-center gap-2 ${
                    matchesConfirm ? "text-emerald-400" : "text-white/60"
                  }`}
                >
                  <CheckCircle2 size={15} className="shrink-0" />
                  <span>Passwords match</span>
                </li>
              </ul>
            </div>

            <div className="flex flex-col-reverse gap-3 pt-1 sm:flex-row">
              <button
                type="button"
                onClick={() => {
                  setError("");
                  setSuccess("");
                  resetForm();
                }}
                disabled={loading}
                className="flex-1 rounded-xl border border-white/15 bg-white/5 px-4 py-3 text-sm font-semibold text-white transition hover:bg-white/10 disabled:opacity-50"
              >
                Back to Step 1
              </button>
              <button
                type="submit"
                disabled={loading}
                className="flex-[2] flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#FF9913] to-[#ffb64d] px-5 py-3 text-base font-bold text-black shadow-lg transition hover:brightness-105 disabled:cursor-not-allowed disabled:opacity-50"
              >
                <ShieldCheck size={18} />
                <span>{loading ? "Updating..." : "Change Password"}</span>
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
}
