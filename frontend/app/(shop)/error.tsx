"use client";
import { useShop } from "@/components/ctx";
export default function ErrorPage({ reset }: { reset: () => void }) {
  const { t } = useShop();
  return <div className="wrap py-24"><h1 className="text-3xl">{t("errorTitle")}</h1><p className="mt-2 text-soft">{t("offline")}</p><button className="btn btn-main mt-6" onClick={reset}>{t("tryAgain")}</button></div>;
}
