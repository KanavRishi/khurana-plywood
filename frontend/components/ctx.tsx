"use client";
import NextLink from "next/link";
import { useRouter } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ComponentProps, type ReactNode } from "react";
import { api } from "@/lib/api";
import { translator, type Locale, type TFn } from "@/lib/i18n";
import type { Bootstrap, Cart, User } from "@/lib/types";

type Toast = { text: string; href?: string; action?: string; bad?: boolean };
type Shop = { boot: Bootstrap; locale: Locale; t: TFn; href: (p: string) => string; user: User | null; ready: boolean; setUser: (u: User | null) => void; cart: Cart | null; setCart: (c: Cart) => void; wish: number[]; toggleWish: (id: number) => void; toast: (t: Toast) => void; reload: () => Promise<void> };
const Ctx = createContext<Shop>(null as never);
export const useShop = () => useContext(Ctx);

export function ShopProvider({ boot, locale, children }: { boot: Bootstrap; locale: Locale; children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [ready, setReady] = useState(false);
  const [cart, setCart] = useState<Cart | null>(null);
  const [wish, setWish] = useState<number[]>([]);
  const [note, setNote] = useState<Toast | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  const router = useRouter();
  const t = useMemo(() => translator(locale), [locale]);
  const href = useCallback((p: string) => (locale === "en" ? p : `/${locale}${p === "/" ? "" : p}`), [locale]);
  const toast = useCallback((x: Toast) => { clearTimeout(timer.current); setNote(x); timer.current = setTimeout(() => setNote(null), 5000); }, []);
  const reload = useCallback(async () => {
    const { user } = await api<{ user: User | null }>("/me").catch(() => ({ user: null }));
    setUser(user);
    const [c, w] = await Promise.all([api<Cart>("/cart").catch(() => null), user ? api<{ ids: number[] }>("/wishlist").catch(() => ({ ids: [] })) : { ids: [] }]);
    if (c) setCart(c);
    setWish(w.ids);
    setReady(true);
  }, []);
  useEffect(() => { reload(); }, [reload]);
  const toggleWish = useCallback(async (id: number) => {
    if (!user) return router.push(href("/login") + "?next=" + encodeURIComponent(location.pathname + location.search));
    setWish((w) => (w.includes(id) ? w.filter((x) => x !== id) : [...w, id]));
    try { setWish((await api<{ ids: number[] }>(`/wishlist/${id}`, { method: "POST" })).ids); } catch (e) { toast({ text: (e as Error).message, bad: true }); reload(); }
  }, [user, href, router, toast, reload]);

  return (
    <Ctx.Provider value={{ boot, locale, t, href, user, ready, setUser, cart, setCart, wish, toggleWish, toast, reload }}>
      {children}
      <div aria-live="polite" className="fixed inset-x-3 bottom-4 z-50 flex justify-center pointer-events-none">
        {note && <div className={`pointer-events-auto flex items-center gap-5 rounded px-4 py-3 text-white ${note.bad ? "bg-bad" : "bg-forest-deep"}`}><span>{note.text}</span>{note.href && <NextLink className="font-semibold underline underline-offset-4" href={note.href} onClick={() => setNote(null)}>{note.action}</NextLink>}</div>}
      </div>
    </Ctx.Provider>
  );
}

/** A link that stays in the visitor's language. */
export function Link({ href: h, ...p }: Omit<ComponentProps<typeof NextLink>, "href"> & { href: string }) {
  const { href } = useShop();
  return <NextLink href={h.startsWith("/") ? href(h) : h} {...p} />;
}
