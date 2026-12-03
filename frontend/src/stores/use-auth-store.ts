import { create } from "zustand";
import { devtools, persist } from "zustand/middleware";
import axios from "axios";
import type { User } from "@/types";
import type { AuthLoginPayload, AuthRegisterPayload } from "@/types/api";
import { loginApi, adminLoginApi, registerApi, logoutApi, googleLoginApi } from "@/services/auth.service";
import { updateUserProfile } from "@/services/profile.service";
import { MOCK_USER, MOCK_TOKEN } from "@/lib/mock/data";

export interface AuthState {
  user: User | null;
  token: string | null;
  refreshToken: string | null;
  role: "guest" | "user" | "admin";
  isAuthenticated: boolean;
  isLoading: boolean;
  error: string | null;
}

export interface AuthActions {
  login: (credentials: AuthLoginPayload) => Promise<void>;
  loginWithGoogle: (googleToken: string) => Promise<void>;
  register: (payload: AuthRegisterPayload) => Promise<void>;
  logout: () => void;
  setToken: (token: string | null) => void;
  setRefreshToken: (refreshToken: string | null) => void;
  setUser: (user: User | null) => void;
  updateUser: (user: Partial<User>) => void;
  clearError: () => void;
}

export type AuthStore = AuthState & AuthActions;

export const useAuthStore = create<AuthStore>()(
  devtools(
    persist(
      (set, get) => ({
        user: null,
        token: null,
        refreshToken: null,
        role: "guest",
        isAuthenticated: false,
        isLoading: false,
        error: null,

        login: async (credentials) => {
          set({ isLoading: true, error: null });
          try {
            if (!credentials.email) {
              throw new Error("Email is required");
            }

            const executeAdminAuth = async () => {
              const adminRes = await adminLoginApi({
                email: credentials.email,
                password: credentials.password || "password",
              });
              const apiData = adminRes?.data;
              const token = apiData?.token;
              if (token) {
                if (typeof window !== "undefined") {
                  localStorage.setItem("gamezygo-admin-token", token);
                }
                const adminObj = apiData?.admin;
                const mappedUser: User = {
                  id: String(adminObj?.id || 1),
                  name: adminObj?.name || "Administrator",
                  email: adminObj?.email || credentials.email,
                  role: "admin",
                  avatarUrl: MOCK_USER.avatarUrl,
                  phone: null,
                };

                set({
                  user: mappedUser,
                  token,
                  refreshToken: null,
                  role: "admin",
                  isAuthenticated: true,
                  isLoading: false,
                });
                return true;
              }
              return false;
            };

            // Priority 1: If explicitly logging into admin or email contains "admin"
            const shouldTryAdminFirst =
              credentials.isAdmin || credentials.email.toLowerCase().includes("admin");

            if (shouldTryAdminFirst) {
              try {
                const ok = await executeAdminAuth();
                if (ok) return;
              } catch (adminErr) {
                // If explicit admin login failed with 401/422, surface error
                if (
                  credentials.isAdmin &&
                  axios.isAxiosError(adminErr) &&
                  adminErr.response &&
                  (adminErr.response.status === 401 || adminErr.response.status === 422)
                ) {
                  const msg =
                    (adminErr.response.data as { message?: string })?.message ||
                    "Email atau password admin tidak valid.";
                  throw new Error(msg);
                }
              }
            }

            // Priority 2: Standard user login
            try {
              const res = await loginApi({
                email: credentials.email,
                password: credentials.password || "password",
              });

              const apiData = res?.data;
              const token =
                apiData?.token ||
                apiData?.access_token ||
                (res as unknown as { token?: string })?.token ||
                MOCK_TOKEN;
              const refreshToken = apiData?.refresh_token || null;
              const apiUser = apiData?.user;

              const mappedUser: User = apiUser
                ? {
                    id: String(apiUser.id),
                    name: apiUser.name || credentials.email.split("@")[0],
                    email: apiUser.email || credentials.email,
                    role: apiUser.role === "admin" ? "admin" : "customer",
                    status: apiUser.status || "active",
                    avatarUrl: apiUser.avatar_url || MOCK_USER.avatarUrl,
                    phone: apiUser.phone || null,
                  }
                : {
                    ...MOCK_USER,
                    email: credentials.email,
                  };

              const mappedRole: "guest" | "user" | "admin" =
                mappedUser.role === "admin" ? "admin" : "user";

              if (mappedRole === "admin" && typeof window !== "undefined" && token) {
                localStorage.setItem("gamezygo-admin-token", token);
              }

              if (typeof window !== "undefined") {
                try {
                  localStorage.removeItem("gamezygo-cart-storage");
                  localStorage.removeItem("gamezygo_my_requests");
                  localStorage.removeItem("gamezygo_user_reviews");
                  sessionStorage.removeItem("gamezygo_checkout_items");
                } catch {
                  // ignore
                }
              }

              set({
                user: mappedUser,
                token,
                refreshToken,
                role: mappedRole,
                isAuthenticated: true,
                isLoading: false,
              });
            } catch (userErr) {
              // Priority 3: Fallback check admin guard for admins with regular emails
              if (!shouldTryAdminFirst) {
                try {
                  const ok = await executeAdminAuth();
                  if (ok) return;
                } catch {
                  // ignore fallback error and throw original userErr below
                }
              }

              if (axios.isAxiosError(userErr) && userErr.response) {
                const errData = (userErr.response.data || {}) as {
                  code?: string;
                  message?: string;
                };
                const rawMsg = errData.message || "";
                const isBanned =
                  errData.code === "ACCOUNT_BANNED" ||
                  /\bbanned\b|ter-ban/i.test(rawMsg);
                const msg = isBanned
                  ? "Akun Anda telah ter-ban. Silakan hubungi tim support."
                  : rawMsg || "Email atau kata sandi tidak sesuai.";
                throw new Error(msg);
              }
              throw userErr;
            }
          } catch (err) {
            const message =
              err instanceof Error ? err.message : "Failed to login";
            set({
              error: message,
              isLoading: false,
            });
            throw err;
          }
        },

        loginWithGoogle: async (googleToken: string) => {
          set({ isLoading: true, error: null });
          try {
            // Fetch live Google profile photo directly using the OAuth access token (for non-admin customers)
            let googlePicture: string | null = null;
            try {
              const gRes = await fetch("https://www.googleapis.com/oauth2/v3/userinfo", {
                headers: { Authorization: `Bearer ${googleToken}` },
              });
              if (gRes.ok) {
                const gData = (await gRes.json()) as { picture?: string };
                if (typeof gData?.picture === "string" && gData.picture.trim()) {
                  googlePicture = gData.picture.trim();
                }
              }
            } catch {
              // Non-blocking: fall back to backend avatar_url
            }

            const res = await googleLoginApi(googleToken);
            const apiData = res?.data;
            const token =
              apiData?.token ||
              apiData?.access_token ||
              (res as unknown as { token?: string })?.token;
            const refreshToken = apiData?.refresh_token || null;
            const apiUser = apiData?.user;

            if (!token) {
              throw new Error("Token autentikasi tidak ditemukan dari server.");
            }

            const isAdminAccount = apiUser?.role === "admin";
            const backendAvatar = apiUser?.avatar_url || "";
            const isBrokenOrPlaceholderBackendAvatar =
              !backendAvatar ||
              backendAvatar.includes("ui-avatars.com") ||
              backendAvatar.includes("/storage/");
            const resolvedAvatar =
              !isAdminAccount && googlePicture && isBrokenOrPlaceholderBackendAvatar
                ? googlePicture
                : backendAvatar || (!isAdminAccount && googlePicture ? googlePicture : MOCK_USER.avatarUrl);

            const mappedUser: User = apiUser
              ? {
                  id: String(apiUser.id),
                  name: apiUser.name || "Pengguna Google",
                  email: apiUser.email || "",
                  role: isAdminAccount ? "admin" : "customer",
                  status: apiUser.status || "active",
                  avatarUrl: resolvedAvatar,
                  phone: apiUser.phone || null,
                }
              : {
                  ...MOCK_USER,
                  name: "Pengguna Google",
                  avatarUrl: googlePicture || MOCK_USER.avatarUrl,
                };

            const mappedRole: "guest" | "user" | "admin" =
              mappedUser.role === "admin" ? "admin" : "user";

            if (typeof window !== "undefined") {
              try {
                localStorage.removeItem("gamezygo-cart-storage");
                sessionStorage.removeItem("gamezygo_checkout_items");
              } catch {
                // ignore
              }
            }

            set({
              user: mappedUser,
              token,
              refreshToken,
              role: mappedRole,
              isAuthenticated: true,
              isLoading: false,
            });

            // Sync fresh Google profile photo into backend DB if backend had placeholder/broken avatar
            if (
              !isAdminAccount &&
              googlePicture &&
              isBrokenOrPlaceholderBackendAvatar
            ) {
              updateUserProfile({ avatar_url: googlePicture }).catch(() => {
                // Non-blocking sync
              });
            }
          } catch (err) {
            let message = "Gagal login dengan Google";
            if (axios.isAxiosError(err) && err.response) {
              const errData = (err.response.data || {}) as {
                code?: string;
                message?: string;
              };
              const rawMsg = errData.message || "";
              const isBanned =
                errData.code === "ACCOUNT_BANNED" ||
                /\bbanned\b|ter-ban/i.test(rawMsg);
              message = isBanned
                ? "Akun Anda telah ter-ban. Silakan hubungi tim support."
                : rawMsg || message;
            } else if (err instanceof Error && err.message) {
              message = /\bbanned\b|ter-ban/i.test(err.message)
                ? "Akun Anda telah ter-ban. Silakan hubungi tim support."
                : err.message;
            }
            set({
              error: message,
              isLoading: false,
            });
            throw new Error(message);
          }
        },

        register: async (payload) => {
          set({ isLoading: true, error: null });
          try {
            try {
              const res = await registerApi(payload);
              const apiData = res?.data;
              const token =
                apiData?.token ||
                apiData?.access_token ||
                (res as unknown as { token?: string })?.token ||
                MOCK_TOKEN;
              const refreshToken = apiData?.refresh_token || null;
              const apiUser = apiData?.user;

              const mappedUser: User = apiUser
                ? {
                    id: String(apiUser.id),
                    name: apiUser.name || payload.name,
                    email: apiUser.email || payload.email,
                    role: apiUser.role === "admin" ? "admin" : "customer",
                    status: apiUser.status || "active",
                    avatarUrl: apiUser.avatar_url || MOCK_USER.avatarUrl,
                    phone: apiUser.phone || null,
                  }
                : {
                    ...MOCK_USER,
                    name: payload.name,
                    email: payload.email,
                  };

              const mappedRole: "guest" | "user" | "admin" =
                mappedUser.role === "admin" ? "admin" : "user";

              if (typeof window !== "undefined") {
                try {
                  localStorage.removeItem("gamezygo-cart-storage");
                  localStorage.removeItem("gamezygo_my_requests");
                  localStorage.removeItem("gamezygo_user_reviews");
                  sessionStorage.removeItem("gamezygo_checkout_items");
                } catch {
                  // ignore
                }
              }

              set({
                user: mappedUser,
                token,
                refreshToken,
                role: mappedRole,
                isAuthenticated: true,
                isLoading: false,
              });
              return;
            } catch (apiErr) {
              if (
                axios.isAxiosError(apiErr) &&
                apiErr.response &&
                apiErr.response.status === 422
              ) {
                const msg =
                  (apiErr.response.data as { message?: string })?.message ||
                  "Data pendaftaran tidak valid.";
                throw new Error(msg);
              }
            }

            // Fallback when backend is offline
            set({
              user: {
                ...MOCK_USER,
                name: payload.name,
                email: payload.email,
              },
              token: MOCK_TOKEN,
              role: "user",
              isAuthenticated: true,
              isLoading: false,
            });
          } catch (err) {
            const message =
              err instanceof Error ? err.message : "Failed to register";
            set({
              error: message,
              isLoading: false,
            });
            throw err;
          }
        },

        logout: () => {
          const currentToken = get().token;
          if (currentToken && currentToken !== MOCK_TOKEN) {
            logoutApi().catch(() => {
              // Ignore network/401 errors during logout cleanup
            });
          }
          if (typeof window !== "undefined") {
            try {
              localStorage.removeItem("gamezygo-admin-token");
              localStorage.removeItem("gamezygo-cart-storage");
              localStorage.removeItem("gamezygo_my_requests");
              localStorage.removeItem("gamezygo_user_reviews");
              sessionStorage.removeItem("gamezygo_checkout_items");
            } catch {
              // ignore
            }
          }
          set({
            user: null,
            token: null,
            refreshToken: null,
            role: "guest",
            isAuthenticated: false,
          });
        },

        setToken: (token) => {
          set({
            token,
            isAuthenticated: Boolean(token),
          });
        },

        setRefreshToken: (refreshToken) => {
          set({
            refreshToken,
          });
        },

        setUser: (user) => {
          set({
            user,
            role: user ? (user.role === "admin" ? "admin" : "user") : "guest",
            isAuthenticated: Boolean(user),
          });
        },

        updateUser: (updatedFields) => {
          set((state) => {
            const updatedUser = state.user
              ? { ...state.user, ...updatedFields }
              : null;
            const updatedRole = updatedUser
              ? updatedUser.role === "admin"
                ? ("admin" as const)
                : ("user" as const)
              : ("guest" as const);
            return {
              user: updatedUser,
              role: updatedRole,
            };
          });
        },

        clearError: () => set({ error: null }),
      }),
      {
        name: "gamezygo-auth-storage",
        partialize: (state) => ({
          user: state.user,
          token: state.token,
          refreshToken: state.refreshToken,
          role: state.role,
          isAuthenticated: state.isAuthenticated,
        }),
      }
    ),
    { name: "auth-store" }
  )
);

// Performance-optimized selector hooks
export const useAuthUser = () => useAuthStore((s) => s.user);
export const useAuthToken = () => useAuthStore((s) => s.token);
export const useAuthRole = () => useAuthStore((s) => s.role);
export const useIsAuthenticated = () => useAuthStore((s) => s.isAuthenticated);
export const useAuthLoading = () => useAuthStore((s) => s.isLoading);
export const useAuthError = () => useAuthStore((s) => s.error);
