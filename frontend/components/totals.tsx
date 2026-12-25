"use client";
import { rupees } from "@/lib/format";
import type { Cart } from "@/lib/types";
import { useShop } from "./ctx";
export function Totals({ c, checkout }: { c: Cart; checkout?: boolean }) {
  const { t } = useShop();
  const row = (a: string, b: string, cls = "") => <div className={`flex justify-between gap-4 py-1 ${cls}`}><dt>{a}</dt><dd className="text-right">{b}</dd></div>;
  const saved = Number(c.mrp_total) - Number(c.subtotal) + Number(c.coupon_discount);
  return <dl>{row(t("subtotal"), rupees(c.subtotal))}{c.coupon && row(t("couponOff", { c: c.coupon }), `−${rupees(c.coupon_discount)}`, "text-good")}{row(t("delivery"), c.delivery.charge === null ? (checkout ? t("enterPin") : t("atCheckout")) : Number(c.delivery.charge) === 0 ? t("free") : rupees(c.delivery.charge), c.delivery.charge === null ? "[&_dd]:max-w-40 [&_dd]:text-sm [&_dd]:text-soft" : "")}
    <div className="mt-2 flex items-baseline justify-between border-t pt-3"><dt className="text-lg font-semibold">{t("total")}</dt><dd className="text-2xl font-semibold">{rupees(c.total)}</dd></div><p className="text-right text-sm text-soft">{t("gstIn", { x: rupees(c.tax, true) })}</p>{saved > 0 && <p className="text-right text-sm text-good">{t("youSave", { x: rupees(saved) })}</p>}</dl>;
}
