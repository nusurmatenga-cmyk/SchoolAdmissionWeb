const getApiBaseUrl = () => {
  const configuredUrl = import.meta.env.VITE_API_BASE_URL;
  if (configuredUrl) return configuredUrl.replace(/\/+$/, '');
  if (import.meta.env.DEV) return '/backend/api';

  const webPath = window.location.pathname;
  const webFolderIndex = webPath.toLowerCase().indexOf('/schooladmissionweb');
  const webFolderPath = webFolderIndex >= 0
    ? webPath.slice(0, webFolderIndex + '/schoolAdmissionWeb'.length)
    : '';
  return `${webFolderPath}/backend/api`;
};

export const API_BASE_URL = getApiBaseUrl();

export async function api(endpoint, { method = 'GET', params, body } = {}) {
  const url = new URL(`${API_BASE_URL}/${endpoint}`, window.location.origin);
  Object.entries(params || {}).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      url.searchParams.set(key, value);
    }
  });

  let response;
  try {
    response = await fetch(url, {
      method,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
  } catch {
    throw new Error(`Could not connect to the admissions API at ${API_BASE_URL}. Check that XAMPP Apache and MySQL are running.`);
  }

  const result = await response.json().catch(() => null);
  if (!response.ok || !result?.success) {
    throw new Error(result?.message || `Request failed (${response.status}).`);
  }
  return result;
}

export const apiGet = (endpoint, params) => api(endpoint, { params });
export const apiPost = (endpoint, body) => api(endpoint, { method: 'POST', body });
export const apiPut = (endpoint, id, body) => api(endpoint, { method: 'PUT', params: { id }, body });
export const apiDelete = (endpoint, id, userId) => api(endpoint, { method: 'DELETE', params: { id, user_id: userId } });