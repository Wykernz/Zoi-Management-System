import { AppState } from 'react-native';
import NetInfo from '@react-native-community/netinfo';

export function subscribeReconnect(onReconnect: () => void): () => void {
  let wasOffline = false;

  const netUnsub = NetInfo.addEventListener((state) => {
    const isOnline = Boolean(state.isConnected && state.isInternetReachable !== false);
    if (!isOnline) {
      wasOffline = true;
      return;
    }
    if (wasOffline) {
      wasOffline = false;
      onReconnect();
    }
  });

  const appSub = AppState.addEventListener('change', (nextState) => {
    if (nextState === 'active') {
      onReconnect();
    }
  });

  return () => {
    netUnsub();
    appSub.remove();
  };
}
