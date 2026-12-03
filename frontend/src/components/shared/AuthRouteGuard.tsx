import * as React from "react";
import { useRouter } from "next/router";
import { useAuthStore } from "@/stores/use-auth-store";
import { isUserProtectedRoute } from "@/constants/routes";
import { fetchUserProfile } from "@/services/profile.service";

export interface AuthRouteGuardProps {
  children: React.ReactNode;
}

/**
 * AuthRouteGuard
 * Intercepts unauthorized direct access to private user dashboard routes.
 *
 * - Allows public & shared routes (/store, /leaderboard, /review, /blogs, etc.) to load freely without delay.
 * - Protects exclusive user routes (/library, /history, /wishlist, /request, /profile, /credentials/*, /checkout).
 * - Redirects guests to /login?redirect=<target_path> and kicks out banned accounts immediately (BUG-067).
 * - Hydration-safe: prevents premature false-redirects during client state rehydration.
 */
export function AuthRouteGuard({ children }: AuthRouteGuardProps) {
  const router = useRouter();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const user = useAuthStore((s) => s.user);
  const role = useAuthStore((s) => s.role);
  const logout = useAuthStore((s) => s.logout);
  const setUser = useAuthStore((s) => s.setUser);
  const [isHydrated, setIsHydrated] = React.useState(false);

  // Monitor Zustand persistence hydration
  React.useEffect(() => {
    const syncState = () => {
      if (typeof window !== "undefined") {
        try {
          const raw = localStorage.getItem("gamezygo-auth-storage");
          if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed?.state?.isAuthenticated) {
              if (!useAuthStore.getState().isAuthenticated) {
                useAuthStore.setState({
                  user: parsed.state.user,
                  token: parsed.state.token,
                  refreshToken: parsed.state.refreshToken,
                  role: parsed.state.role,
                  isAuthenticated: true,
                });
              }
            }
          }
        } catch {
          // ignore parsing error
        }
      }
      setIsHydrated(true);
    };

    if (useAuthStore.persist?.hasHydrated?.()) {
      syncState();
    } else {
      const unsub = useAuthStore.persist?.onFinishHydration?.(() => {
        syncState();
      });

      const timer = setTimeout(syncState, 50);

      return () => {
        unsub?.();
        clearTimeout(timer);
      };
    }
  }, []);

  const isProtected =
    isUserProtectedRoute(router.pathname) || isUserProtectedRoute(router.asPath);
  const isBanned = String(user?.status || "").toLowerCase() === "banned";

  // Live session check against backend on protected customer routes so newly banned accounts are kicked out immediately
  React.useEffect(() => {
    if (!isHydrated || !isProtected || !isAuthenticated || role === "admin") {
      return;
    }

    if (isBanned) {
      logout();
      router.replace("/login?banned=1");
      return;
    }

    let isCancelled = false;
    fetchUserProfile()
      .then((res) => {
        if (isCancelled) return;
        const serverStatus = res?.data?.status;
        if (String(serverStatus || "").toLowerCase() === "banned") {
          logout();
          router.replace("/login?banned=1");
        } else if (serverStatus && user && user.status !== serverStatus) {
          setUser({ ...user, status: serverStatus });
        }
      })
      .catch(() => {
        // 403 banned and 401 expired are handled globally by api-client interceptor
      });

    return () => {
      isCancelled = true;
    };
  }, [isHydrated, isProtected, isAuthenticated, role, isBanned, router.pathname, logout, setUser, user, router]);

  // Perform redirect when state is fully hydrated and user is unauthenticated
  React.useEffect(() => {
    if (isHydrated && isProtected && !isAuthenticated) {
      const destination = router.asPath || router.pathname;
      router.replace(`/login?redirect=${encodeURIComponent(destination)}`);
    }
  }, [isHydrated, isProtected, isAuthenticated, router]);

  // 1. If not a protected route, render immediately (zero delay for public/shared routes)
  if (!isProtected) {
    return <>{children}</>;
  }

  // 2. If it is a protected route but state hasn't hydrated, user is not logged in, or account is banned:
  // Render a clean glassmorphic loading screen to prevent private content flash (FOUC)
  if (!isHydrated || !isAuthenticated || isBanned) {
    return (
      <div className="min-h-screen w-full flex flex-col items-center justify-center bg-deep-blue-950 text-gray-100 select-none">
        <div className="flex flex-col items-center gap-4 p-8 rounded-2xl bg-white/5 border border-gradient-secondary backdrop-blur-md shadow-2xl animate-fade-in">
          {/* Animated Spinner with brand gradient styling */}
          <div className="relative w-12 h-12 flex items-center justify-center">
            <div className="absolute inset-0 rounded-full border-2 border-rose-500/20" />
            <div className="w-12 h-12 rounded-full border-2 border-transparent border-t-rose-500 border-r-rose-400 animate-spin" />
          </div>
          <div className="flex flex-col items-center gap-1 text-center">
            <p className="text-body-sm font-semibold text-gray-200">
              Memeriksa Akses Akun...
            </p>
            <p className="text-body-xs text-gray-400">
              Mengarahkan Anda ke halaman masuk
            </p>
          </div>
        </div>
      </div>
    );
  }

  // 3. User is authenticated and permitted: render page
  return <>{children}</>;
}
