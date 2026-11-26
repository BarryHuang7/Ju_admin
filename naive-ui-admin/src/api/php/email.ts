import { httpHyperf } from '@/utils/http/axios';

export function sendEmail(params) {
  return httpHyperf.request({
    url: '/sendEmail',
    method: 'POST',
    params,
    headers: {
      'Content-Type': 'application/json',
    },
  });
}
