import { AppState } from 'react-native';
import NetInfo from '@react-native-community/netinfo';

export function subscribeReconnect(onReconnect: () => void): () => void {
  const netUnsub = NetInfo.addEventListener((state) => {
    if (state.isConnected && state.isInternetReachable !== false) {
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
