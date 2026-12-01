import http from 'k6/http';
import { check, sleep } from 'k6';

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const email = __ENV.PERF_EMAIL || 'perf.guru@local.test';
const password = __ENV.PERF_PASSWORD || 'LocalPerfOnly!123';
export const options = { vus: Number(__ENV.VUS || 1), duration: __ENV.DURATION || '30s', thresholds: { http_req_failed: ['rate<0.01'] } };

export function setup() {
  const response = http.post(`${baseUrl}/api/login`, JSON.stringify({ email, password }), { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } });
  check(response, { 'login 200': r => r.status === 200, 'token exists': r => !!r.json('data.token') || !!r.json('token') });
  return { token: response.json('data.token') || response.json('token') };
}

export default function (data) {
  const params = { headers: { Authorization: `Bearer ${data.token}`, Accept: 'application/json' } };
  check(http.get(`${baseUrl}/api/guru/materi`, params), { 'list 200': r => r.status === 200 });
  check(http.get(`${baseUrl}/api/guru/materi?search=Performance%200500&status=published&tingkatan=7`, params), { 'search/filter 200': r => r.status === 200 });
  sleep(1);
}
