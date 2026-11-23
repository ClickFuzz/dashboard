// clickfuzz-site-router — Cloudflare Worker
//
// Routes *.clickfuzz.com and Cloudflare for SaaS custom hostnames to the
// hosted-site PHP runtime at sites.clickfuzz.com.
//
// Required secret binding (set in Cloudflare Dashboard, never in source):
//   Workers & Pages → clickfuzz-site-router → Settings → Variables and Secrets
//   Name: CFZ_ORIGIN_SECRET   Type: Secret
//
// The same value must be set in /home/xqsfhrlj/runtime-secrets.php on CrocWeb:
//   define('CFZ_ORIGIN_SECRET', '<same-value>');

export default {
  async fetch(request, env) {
    // Fail closed: refuse all traffic if the secret binding is absent or empty.
    // Prevents the Worker from forwarding unauthenticated requests to origin.
    if (!env.CFZ_ORIGIN_SECRET) {
      return new Response("Service Unavailable\n", { status: 503 });
    }

    const incomingUrl = new URL(request.url);
    const originalHost = incomingUrl.hostname;

    const originUrl = new URL(request.url);
    originUrl.protocol = "https:";
    originUrl.hostname = "sites.clickfuzz.com";

    const headers = new Headers(request.headers);
    headers.set("X-ClickFuzz-Host", originalHost);
    headers.delete("host");

    // Strip any client-supplied value before setting the Worker-controlled secret.
    // Prevents external callers from injecting a forged X-CFZ-Origin-Secret header.
    headers.delete("X-CFZ-Origin-Secret");
    headers.set("X-CFZ-Origin-Secret", env.CFZ_ORIGIN_SECRET);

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
