import { NextResponse, type NextRequest } from "next/server";

/** /hi/... and /pa/... are the same pages in Hindi and Punjabi. English has no prefix. */
export function proxy(req: NextRequest) {
  const url = req.nextUrl.clone();
  const m = url.pathname.match(/^\/(hi|pa)(\/.*)?$/);
  const headers = new Headers(req.headers);
  headers.set("x-locale", m ? m[1] : "en");
  headers.set("x-path", m ? m[2] || "/" : url.pathname);
  if (!m) return NextResponse.next({ request: { headers } });
  url.pathname = m[2] || "/";
  return NextResponse.rewrite(url, { request: { headers } });
}

export const config = { matcher: ["/((?!api/|storage/|_next/|favicon|icon|robots.txt|sitemap.xml).*)"] };
