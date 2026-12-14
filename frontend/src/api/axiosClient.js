import axios from 'axios';
import { API_BASE_URL, AUTH_TOKEN_KEY, IS_DEMO } from '../config';

const axiosClient = axios.create({
  baseURL: API_BASE_URL,
  // The portfolio demo answers requests in the browser instead of over HTTP.
  ...(IS_DEMO && { adapter: (config) => import('../demo/demoApi').then((demo) => demo.default(config)) }),
});

// Attach the JWT (when present) to every outgoing request.
axiosClient.interceptors.request.use((requestConfig) => {
  const token = localStorage.getItem(AUTH_TOKEN_KEY);
  if (token) {
    requestConfig.headers.Authorization = `Bearer ${token}`;
    // Some shared hosts strip the Authorization header before PHP sees it;
    // the PHP backend falls back to this copy.
    requestConfig.headers['X-Auth-Token'] = token;
  }
  return requestConfig;
});

export default axiosClient;
