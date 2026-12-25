import { SITE } from "@/lib/server";
export default function robots() { return { rules: { userAgent: "*", allow: "/", disallow: ["/admin", "/account", "/cart", "/checkout", "/order/", "/quote/", "/login", "/hi/account", "/pa/account", "/hi/cart", "/pa/cart", "/hi/checkout", "/pa/checkout", "/hi/order/", "/pa/order/"] }, sitemap: `${SITE}/sitemap.xml` }; }
