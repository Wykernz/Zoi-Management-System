import { useWindowDimensions } from 'react-native';

export const MAX_CONTENT_WIDTH = 1120;
export const MAX_DOCK_WIDTH = 560;

export function useResponsive() {
  const { width, height } = useWindowDimensions();
  const isCompact = width < 380;
  const isWidePhoneOrTablet = width >= 640;
  const isTablet = width >= 640;
  const isDesktop = width >= 1024;

  return {
    width,
    height,
    isCompact,
    isWidePhoneOrTablet,
    isTablet,
    isDesktop,
    kpiBasis: (isTablet ? '23%' : '47%') as '23%' | '47%',
    contentStyle: {
      width: '100%' as const,
      maxWidth: isDesktop ? MAX_CONTENT_WIDTH : 860,
      alignSelf: 'center' as const,
    },
  };
}
