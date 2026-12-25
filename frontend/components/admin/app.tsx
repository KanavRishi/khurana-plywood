"use client";
import { LogOut, Menu, Store, X } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { Suspense, useCallback, useEffect, useMemo, useState } from "react";
import { api } from "@/lib/api";
import type { User } from "@/lib/types";
import { Mark } from "../art";
import { CategoriesScreen, ImportScreen, ProductEdit, ProductsScreen } from "./catalogue";
import { AdminCtx, type Options } from "./kit";
import { DashboardScreen, InsightsScreen, ReportsScreen } from "./overview";
import { CustomerScreen, CustomersScreen, OrderScreen, OrdersScreen, QuoteScreen, QuotesScreen, ReturnsScreen, SupportScreen } from "./sales";
import { AuditScreen, PriceListScreen, ResourceScreen, ReviewsScreen, RolesScreen, SettingsScreen, StaffScreen } from "./setup";
import { MovementsScreen, PurchaseEdit, PurchaseScreen, PurchasesScreen, StockScreen, SupplierScreen } from "./stock";

const NAV: [string, [string, string, string][]][] = [
  ["Overview", [["", "Dashboard", "dashboard.view"], ["insights", "Insights and reorder", "reports.view"], ["reports", "Reports", "reports.view"]]],
  ["Sales", [["orders", "Orders", "orders.view"], ["returns", "Returns", "orders.view"], ["quotations", "Quotations", "quotations.manage"], ["customers", "Customers", "customers.view"], ["support", "Messages", "customers.manage"]]],
  ["Catalogue", [["products", "Products", "catalogue.manage"], ["categories", "Categories", "catalogue.manage"], ["brands", "Brands", "catalogue.manage"], ["attributes", "Attributes", "catalogue.manage"], ["reviews", "Reviews", "content.manage"]]],
  ["Stock", [["stock", "Stock", "inventory.view"], ["movements", "Stock history", "inventory.view"], ["purchases", "Purchase orders", "purchases.manage"], ["suppliers", "Suppliers", "purchases.manage"], ["locations", "Locations", "settings.manage"]]],
  ["Pricing and offers", [["price-lists", "Dealer price lists", "prices.manage"], ["price-tiers", "Volume discounts", "prices.manage"], ["promotions", "Promotions", "promotions.manage"], ["coupons", "Coupons", "promotions.manage"], ["banners", "Homepage banners", "content.manage"]]],
  ["Setup", [["settings", "Shop settings", "settings.manage"], ["delivery-zones", "Delivery areas", "settings.manage"], ["staff", "Staff", "staff.manage"], ["roles", "Roles", "staff.manage"], ["audit", "Activity log", "audit.view"]]],
];

export function AdminApp() {
  const at = usePathname();
  const path = at.split("/").slice(2).map(decodeURIComponent);
  const [user, setUser] = useState<User | null | undefined>(undefined);
  const [opts, setOpts] = useState<Options | null>(null);
  const [note, setNote] = useState<{ t: string; bad?: boolean } | null>(null);
  const [menu, setMenu] = useState(false);
  const [fail, setFail] = useState("");
  const reloadOpts = useCallback(async () => setOpts(await api("/admin/options")), []);
  useEffect(() => { api("/me").then(async ({ user: u }) => { if (u?.is_staff) await reloadOpts(); setUser(u); }).catch((e) => setFail(e.message)); }, [reloadOpts]);
  useEffect(() => setMenu(false), [at]);
  const say = useCallback((t: string, bad?: boolean) => { setNote({ t, bad }); }, []);
  useEffect(() => { if (!note) return; const id = setTimeout(() => setNote(null), note.bad ? 7000 : 3500); return () => clearTimeout(id); }, [note]);
  const ctx = useMemo(() => user && opts ? { user, can: (p: string) => user.permissions.includes(p), opts, reloadOpts, say } : null, [user, opts, reloadOpts, say]);

  if (fail) return <div className="p-10"><p className="text-bad">{fail}</p><button className="btn btn-main mt-4" onClick={() => location.reload()}>Try again</button></div>;
  if (user === undefined) return <div className="p-10"><div className="skeleton h-80" /></div>;
  if (!ctx) return <div className="mx-auto max-w-md p-10"><Mark className="h-12 w-12" /><h1 className="mt-5 text-3xl">Store staff only</h1><p className="mt-2 text-soft">{user ? "You are signed in with a customer account. Sign in with your staff account to open the admin panel." : "Sign in with your staff account to open the admin panel."}</p><a className="btn btn-main mt-6" href="/login?next=/admin">Sign in</a></div>;
  const [a = "", b] = path;
  const id = Number(b);
  const need = NAV.flatMap((g) => g[1]).find((n) => n[0] === a)?.[2];
  const home = NAV.flatMap((g) => g[1]).find((n) => ctx.can(n[2]));
  const screen = () => {
    if (need && !ctx.can(need)) return a === "" && home ? <p>Your role does not include the dashboard. <Link className="link" href={`/admin/${home[0]}`}>Open {home[1].toLowerCase()}</Link></p> : <p>Your role does not include this page. Ask the shop owner if you need it.</p>;
    switch (a) {
      case "": return <DashboardScreen />; case "insights": return <InsightsScreen />; case "reports": return <ReportsScreen />;
      case "orders": return b ? <OrderScreen id={id} /> : <OrdersScreen />; case "returns": return <ReturnsScreen />; case "quotations": return b ? <QuoteScreen id={id} /> : <QuotesScreen />; case "customers": return b ? <CustomerScreen id={id} /> : <CustomersScreen />; case "support": return <SupportScreen />;
      case "products": return b === "import" ? <ImportScreen /> : b ? <ProductEdit key={b} id={b === "new" ? null : id} /> : <ProductsScreen />; case "categories": return <CategoriesScreen />; case "reviews": return <ReviewsScreen />;
      case "stock": return <StockScreen />; case "movements": return <MovementsScreen />; case "purchases": return b === "new" || path[2] === "edit" ? <PurchaseEdit id={b === "new" ? null : id} /> : b ? <PurchaseScreen id={id} /> : <PurchasesScreen />;
      case "suppliers": return b ? <SupplierScreen id={id} /> : <ResourceScreen key={a} name={a} />; case "price-lists": return b ? <PriceListScreen id={id} /> : <ResourceScreen key={a} name={a} />;
      case "settings": return <SettingsScreen />; case "staff": return <StaffScreen />; case "roles": return <RolesScreen />; case "audit": return <AuditScreen />;
      case "brands": case "attributes": case "locations": case "price-tiers": case "promotions": case "coupons": case "banners": case "delivery-zones": return <ResourceScreen key={a} name={a} />;
      default: return <p>There is no such page. <Link className="link" href="/admin">Back to the dashboard</Link></p>;
    }
  };
  const nav = <nav aria-label="Admin" className="space-y-5 p-4">{NAV.map(([g, items]) => { const list = items.filter((i) => ctx.can(i[2])); return list.length > 0 && <div key={g}><p className="px-2 pb-1 text-sm text-gold">{g}</p><ul>{list.map(([h, l]) => <li key={h}><Link href={`/admin${h && "/" + h}`} aria-current={a === h ? "page" : undefined} className={`block rounded-sm px-2 py-1.5 ${a === h ? "bg-paper font-semibold text-forest" : "hover:bg-white/10"}`}>{l}</Link></li>)}</ul></div>; })}</nav>;
  return (
    <AdminCtx.Provider value={ctx}>
      <div className="min-h-screen lg:grid lg:grid-cols-[232px_minmax(0,1fr)]">
        <aside className={`${menu ? "fixed inset-0 z-40 overflow-auto" : "hidden"} bg-forest-deep text-paper lg:sticky lg:top-0 lg:block lg:h-screen lg:overflow-auto`}><div className="flex items-center justify-between p-4 pb-0"><Link href="/admin" className="flex items-center gap-2 text-lg font-semibold" style={{ fontStretch: "84%" }}><Mark light className="h-8 w-8" />Khurana Plywood</Link>{menu && <button className="flex h-11 w-11 items-center justify-center" aria-label="Close menu" onClick={() => setMenu(false)}><X /></button>}</div>{nav}</aside>
        <div className="min-w-0">
          <header className="flex min-h-14 items-center gap-3 border-b bg-white px-4 lg:px-7"><button className="flex h-11 w-11 items-center justify-center lg:hidden" aria-label="Open menu" onClick={() => setMenu(true)}><Menu /></button><span className="ml-auto hidden text-soft sm:inline">{ctx.user.name}</span><a href="/" className="btn btn-line btn-sm"><Store size={16} />View shop</a><button className="btn btn-line btn-sm" onClick={async () => { await api("/auth/logout", { method: "POST" }); location.href = "/login?next=/admin"; }}><LogOut size={16} />Sign out</button></header>
          <main className="p-4 lg:p-7"><Suspense><div key={path.join("/")}>{screen()}</div></Suspense></main>
        </div>
      </div>
      <div aria-live="polite" className="pointer-events-none fixed inset-x-3 bottom-4 z-[60] flex justify-center">{note && <p className={`rounded px-4 py-3 text-white ${note.bad ? "bg-bad" : "bg-forest-deep"}`}>{note.t}</p>}</div>
    </AdminCtx.Provider>
  );
}
