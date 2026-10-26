// clickfuzz-site-router — ROLLBACK VERSION (pre-Phase-1, no origin secret)
// Deploy this to revert to the previous Worker if Phase 1 causes issues.

export default {
  async fetch(request) {
    const incomingUrl = new URL(request.url);
    const originalHost = incomingUrl.hostname;

    const originUrl = new URL(request.url);
    originUrl.protocol = "https:";
    originUrl.hostname = "sites.clickfuzz.com";

    const headers = new Headers(request.headers);
    headers.set("X-ClickFuzz-Host", originalHost);
    headers.delete("host");

    const init = {
      method: request.method,
      headers,
      redirect: "manual",
    };

    if (request.method !== "GET" && request.method !== "HEAD") {
      init.body = request.body;
    }

    return fetch(originUrl.toString(), init);
  },
};
