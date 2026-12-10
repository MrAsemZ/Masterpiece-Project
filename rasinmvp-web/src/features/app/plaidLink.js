const sdkUrl = 'https://cdn.plaid.com/link/v2/stable/link-initialize.js';
let loading;

// Share the load promise and clear it after a failed request.
// Plaid is loaded only when a customer opens the connection flow.
export function loadPlaidLink() {
  if (window.Plaid?.create) return Promise.resolve(window.Plaid);
  if (loading) return loading;

  loading = new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = sdkUrl;
    script.async = true;

    const timer = window.setTimeout(fail, 15000);
    function finish() {
      window.clearTimeout(timer);
      script.onload = null;
      script.onerror = null;
    }
    function fail() {
      finish();
      script.remove();
      reject(new Error('Plaid Link could not load.'));
    }

    script.onload = () => {
      if (!window.Plaid?.create) {
        fail();
        return;
      }
      finish();
      resolve(window.Plaid);
    };
    script.onerror = fail;
    document.head.append(script);
  }).catch(error => {
    loading = undefined;
    throw error;
  });

  return loading;
}
