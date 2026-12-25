"use client";
import { whatsappUrl } from "./chrome";
import { Link, useShop } from "./ctx";
export function StoreCard() {
  const { boot, t } = useShop();
  const s = boot.settings;
  return <div className="bg-sand p-6 md:p-8"><h2 className="text-2xl">{t("visitStore")}</h2><address className="mt-3 text-lg not-italic">{s.store_name}<br />{s.address}{s.city && <>, {s.city}</>} {s.pincode}</address>{s.opening_hours && <p className="mt-3"><span className="font-semibold">{t("hours")}:</span> {s.opening_hours}</p>}
    <div className="mt-5 flex flex-wrap gap-3">{s.phone && <a className="btn btn-main" href={`tel:${s.phone}`}>{t("call")} {s.phone}</a>}{s.whatsapp && <a className="btn btn-line" href={whatsappUrl(s.whatsapp, "")} target="_blank" rel="noreferrer">{t("whatsapp")}</a>}{s.map_url && <a className="btn btn-line" href={s.map_url} target="_blank" rel="noreferrer">{t("directions")}</a>}<Link className="btn btn-line" href="/contact">{t("writeUs")}</Link></div></div>;
}
