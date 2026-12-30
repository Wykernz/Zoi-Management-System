export function subscribeReconnect(onReconnect: () => void): () => void {
  if (typeof window === 'undefined') {
    return () => {};
  }

  const handleOnline = () => onReconnect();
  const handleVisibility = () => {
    if (document.visibilityState === 'visible') {
      onReconnect();
    }
  };
  // iOS WebKit standalone PWA fires pageshow when restored from bfcache
  const handlePageShow = () => onReconnect();
  const handleFocus = () => onReconnect();

  window.addEventListener('online', handleOnline);
  window.addEventListener('pageshow', handlePageShow);
  window.addEventListener('focus', handleFocus);
  document.addEventListener('visibilitychange', handleVisibility);

  return () => {
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('pageshow', handlePageShow);
    window.removeEventListener('focus', handleFocus);
    document.removeEventListener('visibilitychange', handleVisibility);
  };
}
