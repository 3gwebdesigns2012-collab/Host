// k6 load test - public portal checkout (feature 16.05). Target: 50 req/s of the hot read path
// (GET /api/portal/{slug}/packages) plus 5 req/s of the write path (POST /api/portal/{slug}/checkout),
// held for 3 minutes, with the error-rate and p95 thresholds from docs/LOAD-TESTING.md.
//
//   k6 run -e BASE_URL=https://staging.example.co.ke -e SLUG=kahawa-wifi -e PACKAGE_ID=12 \
//          -e METHOD=mpesa_paybill --out json=results.json tests/load/portal-checkout.js
//
// Use a STAGING deployment with a real reseller slug and an enabled package. method=mpesa_paybill never calls
// an external provider (the customer pays from the M-Pesa menu), so the run measures RemitOva itself; the rows it
// creates (isp_clients / billing_payments / client_sessions) are cleaned by platform:reconcile after 7 days or
// by re-running the deployment's seed. Authenticate the checkout with a fresh Idempotency-Key per iteration.
import http from 'k6/http';
import { check, sleep, group } from 'k6';
import { randomString } from 'https://jslib.k6.io/k6-utils/1.4.0/index.js';

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const SLUG = __ENV.SLUG || 'kahawa-wifi';
const PACKAGE_ID = Number(__ENV.PACKAGE_ID || 1);
const METHOD = __ENV.METHOD || 'mpesa_paybill';
const CHANNEL = __ENV.CHANNEL || '';

export const options = {
  scenarios: {
    browse: { executor: 'constant-arrival-rate', rate: 50, timeUnit: '1s', duration: '3m', preAllocatedVUs: 50, maxVUs: 200, exec: 'browse' },
    checkout: { executor: 'constant-arrival-rate', rate: 5, timeUnit: '1s', duration: '3m', preAllocatedVUs: 10, maxVUs: 60, exec: 'checkout', startTime: '10s' },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{scenario:browse}': ['p(95)<400', 'p(99)<800'],
    'http_req_duration{scenario:checkout}': ['p(95)<900', 'p(99)<1500'],
    checks: ['rate>0.99'],
  },
  summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)', 'count'],
};

export function browse() {
  const r = http.get(`${BASE_URL}/api/portal/${SLUG}/packages`, { headers: { Accept: 'application/json', 'User-Agent': 'k6-netbill/16.05' }, tags: { name: 'packages' } });
  check(r, {
    'packages 200': (x) => x.status === 200,
    'packages lists something': (x) => { try { const j = x.json('packages'); return Array.isArray(j) && j.length > 0; } catch (e) { return false; } },
    'not throttled': (x) => x.status !== 429,
  });
  sleep(1);
}

export function checkout() {
  // Each VU iteration uses a distinct phone so the write path creates a client + payment + session like a real customer.
  const phone = `2547${String(10000000 + Math.floor(Math.random() * 89999999)).slice(0, 8)}`;
  const body = { package_id: PACKAGE_ID, phone, method: METHOD, idempotency_key: `k6-${randomString(16)}` };
  if (CHANNEL) body.channel = CHANNEL;
  group('checkout', () => {
    const r = http.post(`${BASE_URL}/api/portal/${SLUG}/checkout`, JSON.stringify(body), { headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'Idempotency-Key': body.idempotency_key }, tags: { name: 'checkout' } });
    check(r, { 'checkout 202': (x) => x.status === 202, 'reference returned': (x) => { try { return typeof x.json('reference') === 'string'; } catch (e) { return false; } } });
    if (r.status === 202) {
      const token = r.json('session_token');
      const s = http.get(`${BASE_URL}/api/portal/session`, { headers: { Accept: 'application/json', Authorization: `Bearer ${token}` }, tags: { name: 'session' } });
      check(s, { 'session 200': (x) => x.status === 200 });
    }
  });
  sleep(2);
}
