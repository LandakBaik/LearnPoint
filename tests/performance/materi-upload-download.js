import http from 'k6/http';
import { check } from 'k6';

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const email = __ENV.PERF_EMAIL || 'perf.guru@local.test';
const password = __ENV.PERF_PASSWORD || 'LocalPerfOnly!123';
const pdf = open('./fixtures/materi-fixture.pdf', 'b');
export const options = { vus: Number(__ENV.VUS || 1), iterations: Number(__ENV.ITERATIONS || 1), thresholds: { http_req_failed: ['rate<0.01'] } };

export function setup() {
  const r = http.post(`${baseUrl}/api/login`, JSON.stringify({ email, password }), { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } });
  return { token: r.json('data.token') || r.json('token') };
}

export default function (data) {
  const params = { headers: { Authorization: `Bearer ${data.token}`, Accept: 'application/json' } };
  const payload = { judul: `Upload performance ${__VU}-${__ITER}`, status: 'published', mapel_id: '1', tingkatan: '7', 'pengampu_kelas_ids[]': '1', file_materi: http.file(pdf, 'materi-fixture.pdf', 'application/pdf') };
  const upload = http.post(`${baseUrl}/api/guru/materi`, payload, params);
  check(upload, { 'upload 201': r => r.status === 201 });
  const id = upload.json('data.id');
  if (id) check(http.get(`${baseUrl}/api/file/materi/${id}`, params), { 'download 200': r => r.status === 200 });
}
