"use client";
import { useState } from "react";
import { rupees } from "@/lib/format";
import type { Product } from "@/lib/types";
import { PlyEdge, plies, shade } from "./art";
import { Link, useShop } from "./ctx";

/** Sheet edges at one common scale. Every thickness and price comes from the live catalogue. */
export function Hero({ product }: { product: Product | null }) {
  const { t } = useShop();
  const sheets = (product?.variants ?? []).filter((v) => v.attributes.thickness && /^8 × 4/.test(v.attributes.size ?? "")).sort((a, b) => Number(a.attributes.thickness) - Number(b.attributes.thickness));
  const [pick, setPick] = useState(() => sheets.find((s) => s.attributes.thickness === "18")?.id ?? sheets[0]?.id);
  const cur = sheets.find((s) => s.id === pick);
  const color = product?.art.swatch ?? "#d8b98a";
  const K = 3.5; // pixels per millimetre
  return (
    <section className="border-b bg-sand">
      <div className="wrap grid items-center gap-8 py-9 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-14 lg:py-12">
        <div>
          <h1 className="text-[2.6rem] sm:text-6xl lg:text-[4.1rem]" style={{ fontStretch: "78%" }}>{t("heroTitle")}</h1>
          <p className="mt-5 max-w-[34rem] text-[1.12rem]">{t("heroBody")}</p>
          <div className="mt-7 flex flex-wrap gap-3"><Link href="/c/plywood" className="btn btn-main">{t("seePlywood")}</Link><Link href="/quote" className="btn btn-line">{t("getQuote")}</Link></div>
        </div>
        {product && cur && (
          <div>
            <div role="radiogroup" aria-label={product.axes.find((a) => a.code === "thickness")?.name} className="flex flex-col gap-[7px]">
              {sheets.map((s) => {
                const mm = Number(s.attributes.thickness), on = s.id === pick, h = Math.round(mm * K);
                return (
                  <button key={s.id} role="radio" aria-checked={on} onClick={() => setPick(s.id)} className="group flex items-center gap-3 text-left">
                    <span className={`w-[4.2rem] shrink-0 whitespace-nowrap text-right leading-none ${on ? "text-2xl font-semibold text-forest" : "text-lg text-soft group-hover:text-ink"}`} style={{ fontStretch: "85%" }}>{mm} mm</span>
                    <span className="relative block min-w-0 flex-1 py-[3px]">
                      <svg width="100%" height={h} viewBox={`0 0 640 ${h}`} preserveAspectRatio="none" aria-hidden="true" className="block transition-[margin] duration-200" style={{ width: on ? "100%" : "calc(100% - 28px)", marginLeft: on ? 0 : 28, outline: on ? `2px solid ${shade("#173f35", 0)}` : undefined, outlineOffset: 2 }}><PlyEdge mm={mm} w={640} h={h} color={color} seed={product.id} /></svg>
                    </span>
                  </button>
                );
              })}
            </div>
            <div className="mt-5 flex flex-wrap items-center justify-between gap-4 pl-[calc(4.2rem+12px)]" aria-live="polite">
              <p><span className="text-[2rem] font-semibold leading-none">{rupees(cur.pricing.price)}</span> <span className="text-soft">{t("perSheet")}</span><br /><span>{product.name}</span></p>
              <Link href={`/p/${product.slug}?v=${cur.id}`} className="btn btn-line">{t("chooseThis", { t: cur.attributes.thickness })}</Link>
            </div>
          </div>
        )}
      </div>
    </section>
  );
}
export { plies };
