// The TYPO3 site as the browser checks reach it: a reverse proxy that passes
// every request through and, once a test armed it, fails form submissions
// like a broken network. A failed submission is answered 502 without CORS
// headers, so the browser's fetch rejects as if the connection was lost:
//
//   request   the submission never reaches TYPO3
//   response  TYPO3 runs it, its answer is lost
//   read      the next GET of the API is answered 503, like a proxy whose
//             TYPO3 is briefly unavailable
//
// PUT /__faults with a JSON list of faults arms them for the next submissions
// and reads in order; GET /__faults lists the faults left and the requests
// TYPO3 got since then.
import { createServer } from 'node:http';

type Fault = 'request' | 'response' | 'read';

const upstream = new URL(process.env.TYPO3_BASE_URL ?? 'http://tca-api-headless.ddev.site').origin;
// Hop-by-hop headers, and those the proxy sets itself; fetch decodes the body.
const own = ['host', 'connection', 'keep-alive', 'transfer-encoding', 'content-length', 'content-encoding', 'accept-encoding'];

let faults: Fault[] = [];
let forwarded: { method: string; path: string; origin: string | null; body: string; status: number; answer: string }[] = [];

createServer(async (request, response) => {
  const url = new URL(request.url ?? '/', upstream);
  const method = request.method ?? 'GET';
  const chunks: Buffer[] = [];
  for await (const chunk of request) {
    chunks.push(chunk as Buffer);
  }
  const body = Buffer.concat(chunks);

  if (url.pathname === '/__faults') {
    if (method === 'PUT') {
      faults = JSON.parse(body.toString()) as Fault[];
      forwarded = [];
      response.writeHead(204).end();
    } else {
      response.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify({ faults, forwarded }));
    }
    return;
  }

  const submission = method === 'POST' && url.pathname.endsWith('/_api/headless_forms');
  const read = method === 'GET' && url.pathname.includes('/_api/');
  const fault = (submission && faults[0] !== 'read') || (read && faults[0] === 'read') ? faults.shift() : undefined;
  if (fault === 'read') {
    response.writeHead(503).end();
    return;
  }
  if (fault === 'request') {
    response.writeHead(502).end();
    return;
  }

  const headers = new Headers();
  for (const [name, value] of Object.entries(request.headers)) {
    if (value !== undefined && !own.includes(name)) {
      headers.set(name, Array.isArray(value) ? value.join(', ') : value);
    }
  }
  let answer: Response;
  try {
    answer = await fetch(url, { method, headers, body: method === 'GET' || method === 'HEAD' ? undefined : body, redirect: 'manual' });
  } catch (error) {
    console.error(`${method} ${url.pathname}: ${String(error)}`);
    response.writeHead(502).end();
    return;
  }
  const content = Buffer.from(await answer.arrayBuffer());
  forwarded.push({ method, path: url.pathname, origin: request.headers.origin ?? null, body: body.toString(), status: answer.status, answer: content.toString() });
  if (fault === 'response') {
    response.writeHead(502).end();
    return;
  }

  const sent: Record<string, string | string[]> = {};
  answer.headers.forEach((value, name) => {
    if (!own.includes(name) && name !== 'set-cookie') {
      sent[name] = value;
    }
  });
  const cookies = answer.headers.getSetCookie();
  if (cookies.length > 0) {
    sent['set-cookie'] = cookies;
  }
  response.writeHead(answer.status, sent).end(content);
}).listen(Number(process.env.PORT ?? 4380), process.env.HOST ?? 'localhost');
