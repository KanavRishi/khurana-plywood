"use client";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useId, useRef, useState, type ReactNode } from "react";
import { api, ApiError } from "@/lib/api";
import type { User } from "@/lib/types";

export type Options = { categories: { id: number; parent_id: number | null; name: string }[]; brands: { id: number; name: string }[]; units: string[]; attributes: { id: number; code: string; name: string; unit: string | null; type: string; is_variant: boolean; category_ids: number[] }[]; locations: { id: number; name: string; code: string }[]; price_lists: { id: number; name: string }[]; suppliers: { id: number; name: string }[] };
type A = { user: User; can: (p: string) => boolean; opts: Options; reloadOpts: () => Promise<void>; say: (t: string, bad?: boolean) => void };
export const AdminCtx = createContext<A>(null as never);
export const useAdmin = () => useContext(AdminCtx);

export function useGet<T = any>(path: string | null) {
  const [data, setData] = useState<T | null>(null);
  const [err, setErr] = useState("");
  const [busy, setBusy] = useState(false);
  const n = useRef(0);
  const load = useCallback(async () => {
    if (!path) return;
    const me = ++n.current;
    setBusy(true); setErr("");
    try { const d = await api<T>(`/admin${path}`); if (me === n.current) setData(d); } catch (e) { if (me === n.current) setErr((e as Error).message); } finally { if (me === n.current) setBusy(false); }
  }, [path]);
  useEffect(() => { load(); }, [load]);
  return { data, err, busy, load, setData };
}

/** Runs an action, shows what happened, and hands back field errors. */
export function useAct() {
  const { say } = useAdmin();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState("");
  const act = async <T,>(fn: () => Promise<T>, ok?: string): Promise<T | undefined> => {
    if (busy) return;
    setBusy(true); setError(""); setErrors({});
    try { const r = await fn(); if (ok) say(ok); return r; }
    catch (e) { const x = e as ApiError; setErrors(x.fields ?? {}); setError(x.message); say(x.message, true); }
    finally { setBusy(false); }
  };
  return { act, busy, errors, error };
}

export function Head({ title, back, children, note }: { title: ReactNode; back?: [string, string]; children?: ReactNode; note?: ReactNode }) {
  return <div className="mb-5 flex flex-wrap items-end justify-between gap-3"><div>{back && <Link href={back[0]} className="link text-sm">{back[1]}</Link>}<h1 className="text-[1.85rem]">{title}</h1>{note && <p className="text-soft">{note}</p>}</div><div className="flex flex-wrap items-center gap-2">{children}</div></div>;
}

const TONE: Record<string, string> = { good: "border-good text-good", warn: "border-[#c5a46d] text-warn", bad: "border-bad text-bad", calm: "border-[#b9b3a5] text-soft" };
const STATE: Record<string, keyof typeof TONE> = { delivered: "good", paid: "good", approved: "good", published: "good", received: "good", converted: "good", active: "good", processed: "good", captured: "good", answered: "good", pending: "warn", payment_processing: "warn", unpaid: "warn", partially_paid: "warn", requested: "warn", scheduled: "warn", partially_received: "warn", open: "warn", draft: "calm", quoted: "calm", cancelled: "bad", rejected: "bad", suspended: "bad", blocked: "bad", failed: "bad", refunded: "bad", returned: "bad", expired: "bad" };
export const words = (s: string) => { const x = s.replace(/_/g, " "); return x[0].toUpperCase() + x.slice(1); };
export function Pill({ s, text }: { s: string; text?: string }) { return <span className={`inline-block whitespace-nowrap border-l-[3px] bg-white px-2 py-0.5 text-[.88rem] font-medium ${TONE[STATE[s] ?? "calm"]}`}>{text ?? words(s)}</span>; }

export function Wait({ err, retry }: { err?: string; retry?: () => void }) { return err ? <div className="border-l-4 border-bad bg-white p-4"><p className="text-bad">{err}</p>{retry && <button className="btn btn-line btn-sm mt-3" onClick={retry}>Try again</button>}</div> : <div className="space-y-3" aria-busy="true">{[1, 2, 3, 4].map((i) => <div key={i} className="skeleton h-12" />)}</div>; }

export function Modal({ title, onClose, children, wide }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => { const d = ref.current!; d.showModal(); return () => d.close(); }, []);
  return <dialog ref={ref} onCancel={(e) => { e.preventDefault(); onClose(); }} aria-label={title} className={`m-auto max-h-[92vh] w-[calc(100%-1.5rem)] overflow-auto bg-paper p-0 text-ink backdrop:bg-ink/50 ${wide ? "max-w-4xl" : "max-w-xl"}`}><div className="flex items-center justify-between border-b px-5 py-3"><h2 className="text-xl">{title}</h2><button className="link" onClick={onClose}>Close</button></div><div className="p-5">{children}</div></dialog>;
}
export function Confirm({ title, body, action, onYes, onClose, bad = true }: { title: string; body?: ReactNode; action: string; onYes: () => void; onClose: () => void; bad?: boolean }) { return <Modal title={title} onClose={onClose}><div>{body}</div><div className="mt-5 flex justify-end gap-3"><button className="btn btn-line" onClick={onClose}>Keep as is</button><button className={`btn ${bad ? "btn-bad" : "btn-main"}`} onClick={() => { onClose(); onYes(); }}>{action}</button></div></Modal>; }

/** ---- Schema-driven form ---- */
export type F = { k: string; label: string; type?: "text" | "number" | "bool" | "select" | "area" | "date" | "datetime" | "multi" | "category" | "password"; options?: [string | number, string][]; hint?: string; full?: boolean; required?: boolean; show?: (v: any) => boolean };
export function Fields({ fields, v, set, errors = {}, cols = 2 }: { fields: F[]; v: any; set: (v: any) => void; errors?: Record<string, string>; cols?: 1 | 2 | 3 }) {
  return <div className={`grid gap-4 ${cols === 3 ? "sm:grid-cols-2 lg:grid-cols-3" : cols === 2 ? "sm:grid-cols-2" : ""}`}>{fields.filter((f) => !f.show || f.show(v)).map((f, i) => <One key={`${f.k}${i}`} f={f} value={v[f.k]} on={(x) => set({ ...v, [f.k]: x })} error={errors[f.k]} />)}</div>;
}
export function One({ f, value, on, error }: { f: F; value: any; on: (v: any) => void; error?: string }) {
  const id = useId(); const { opts } = useAdmin();
  const cls = f.full || f.type === "area" || f.type === "multi" ? "sm:col-span-full" : "";
  if (f.type === "bool") return <label className={`flex min-h-11 items-start gap-2.5 pt-2 ${cls}`}><input type="checkbox" className="mt-1 h-[18px] w-[18px] accent-forest" checked={!!value} onChange={(e) => on(e.target.checked)} /><span>{f.label}{f.hint && <span className="block text-sm text-soft">{f.hint}</span>}</span></label>;
  if (f.type === "multi") return <fieldset className={cls}><legend className="label">{f.label}</legend><div className="grid gap-x-5 sm:grid-cols-2">{(f.options ?? []).map(([x, l]) => <label key={x} className="flex min-h-9 items-center gap-2.5"><input type="checkbox" className="h-[18px] w-[18px] accent-forest" checked={(value ?? []).includes(x)} onChange={() => on((value ?? []).includes(x) ? value.filter((y: any) => y !== x) : [...(value ?? []), x])} />{l}</label>)}</div>{error && <p className="text-sm text-bad">{error}</p>}</fieldset>;
  const p = { id, className: "field", "aria-invalid": !!error, required: f.required, value: value ?? "", onChange: (e: any) => on(e.target.value === "" ? null : e.target.value) };
  return <div className={cls}><label className="label" htmlFor={id}>{f.label}</label>{f.type === "area" ? <textarea rows={4} {...p} /> : f.type === "select" ? <select {...p}>{!f.required && <option value="">None</option>}{f.required && value == null && <option value="">Choose</option>}{f.options!.map(([x, l]) => <option key={x} value={x}>{l}</option>)}</select>
    : f.type === "category" ? <select {...p}><option value="">{f.required ? "Choose" : "Any category"}</option><CategoryOptions list={opts.categories} /></select> : <input type={f.type === "date" ? "date" : f.type === "datetime" ? "datetime-local" : f.type === "password" ? "password" : "text"} inputMode={f.type === "number" ? "decimal" : undefined} autoComplete={f.type === "password" ? "new-password" : "off"} {...p} />}
    {(error || f.hint) && <p className={`mt-1 text-sm ${error ? "text-bad" : "text-soft"}`}>{error || f.hint}</p>}</div>;
}
export function CategoryOptions({ list, parent = null, depth = 0 }: { list: Options["categories"]; parent?: number | null; depth?: number }): ReactNode { return list.filter((c) => c.parent_id === parent).map((c) => [<option key={c.id} value={c.id}>{"\u2003".repeat(depth) + c.name}</option>, <CategoryOptions key={`s${c.id}`} list={list} parent={c.id} depth={depth + 1} />]); }

/** ---- Paged list with filters kept in the address, so Back works ---- */
export type Col = { h: string; num?: boolean; c: (r: any) => ReactNode };
export function List({ path, cols, filters = [], search, empty, actions, reloadKey }: { path: string; cols: Col[]; filters?: { k: string; label: string; options?: [string, string][]; type?: "date" }[]; search?: string; empty: string; actions?: ReactNode; reloadKey?: unknown }) {
  const sp = useSearchParams(), router = useRouter(), at = usePathname();
  const q = sp.toString();
  const g = useGet<any>(`${path}${q ? (path.includes("?") ? "&" : "?") + q : ""}`);
  const [text, setText] = useState(sp.get("q") ?? "");
  const seen = useRef(reloadKey);
  useEffect(() => { if (seen.current !== reloadKey) { seen.current = reloadKey; g.load(); } }, [reloadKey]); // eslint-disable-line react-hooks/exhaustive-deps
  const put = (k: string, v: string) => { const p = new URLSearchParams(sp.toString()); v ? p.set(k, v) : p.delete(k); if (k !== "page") p.delete("page"); router.replace(`${at}${p.size ? `?${p}` : ""}`, { scroll: false }); };
  useEffect(() => { if (text === (sp.get("q") ?? "")) return; const id = setTimeout(() => put("q", text), 300); return () => clearTimeout(id); }, [text]); // eslint-disable-line react-hooks/exhaustive-deps
  const m = g.data?.meta;
  return <div>
    {(search || filters.length > 0 || actions) && <div className="mb-3 flex flex-wrap items-end gap-3">{search && <input type="search" className="field !w-full sm:!w-72" placeholder={search} aria-label={search} value={text} onChange={(e) => setText(e.target.value)} />}
      {filters.map((f) => <label key={f.k} className="text-sm text-soft">{f.type === "date" ? <>{f.label}<input type="date" className="field !min-h-10" value={sp.get(f.k) ?? ""} onChange={(e) => put(f.k, e.target.value)} /></> : <select aria-label={f.label} className="field !w-auto" value={sp.get(f.k) ?? ""} onChange={(e) => put(f.k, e.target.value)}><option value="">{f.label}</option>{f.options!.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>}</label>)}<div className="ml-auto flex gap-2">{actions}</div></div>}
    {!g.data ? <Wait err={g.err} retry={g.load} /> : <><div className={`panel overflow-auto ${g.busy ? "opacity-60" : ""}`}>{g.data.data.length ? <table className="table"><thead><tr>{cols.map((c, i) => <th key={i} className={c.num ? "num" : ""}>{c.h}</th>)}</tr></thead><tbody>{g.data.data.map((r: any, i: number) => <tr key={r.id ?? i} className="hover:bg-sand/60">{cols.map((c, k) => <td key={k} className={c.num ? "num whitespace-nowrap" : ""}>{c.c(r)}</td>)}</tr>)}</tbody></table> : <p className="p-8 text-center text-soft">{empty}</p>}</div>
      {m && m.pages > 1 && <div className="mt-3 flex items-center justify-between"><span className="text-soft">{m.total} in total, page {m.page} of {m.pages}</span><div className="flex gap-2"><button className="btn btn-line btn-sm" disabled={m.page <= 1} onClick={() => put("page", String(m.page - 1))}>Previous</button><button className="btn btn-line btn-sm" disabled={m.page >= m.pages} onClick={() => put("page", String(m.page + 1))}>Next</button></div></div>}</>}
  </div>;
}

/** Type-ahead for one exact size of a product. */
export function VariantPicker({ onPick, label = "Find an item by name, size or SKU" }: { onPick: (v: any) => void; label?: string }) {
  const [q, setQ] = useState(""), [r, setR] = useState<any[]>([]);
  useEffect(() => { if (q.trim().length < 2) return setR([]); const id = setTimeout(() => api(`/admin/variants?q=${encodeURIComponent(q)}`).then((d) => setR(d.data)).catch(() => {}), 220); return () => clearTimeout(id); }, [q]);
  return <div className="relative"><input className="field" value={q} onChange={(e) => setQ(e.target.value)} placeholder={label} aria-label={label} autoComplete="off" />{r.length > 0 && <ul className="panel absolute inset-x-0 z-20 max-h-72 overflow-auto">{r.map((v) => <li key={v.id}><button type="button" className="w-full px-3 py-2 text-left hover:bg-sand" onClick={() => { onPick(v); setQ(""); setR([]); }}><span className="font-medium">{v.name}</span> {v.label}<span className="block text-sm text-soft">{v.sku}, {v.available} {v.unit} available</span></button></li>)}</ul>}</div>;
}
export const download = (path: string) => { location.href = `/api/v1/admin${path}`; };
