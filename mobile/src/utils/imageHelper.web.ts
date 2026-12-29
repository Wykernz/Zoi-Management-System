import * as ImagePicker from 'expo-image-picker';

export interface PickedImageResult {
  uri: string;
  mimeType: string;
  blob: Blob | null;
  fileName: string;
}

const MAX_DIMENSION = 1280;
const JPEG_QUALITY = 0.82;

async function compressWebImage(uri: string): Promise<{ blob: Blob; previewUri: string; mimeType: string }> {
  const res = await fetch(uri);
  const originalBlob = await res.blob();

  if (typeof document === 'undefined' || typeof Image === 'undefined') {
    return { blob: originalBlob, previewUri: uri, mimeType: originalBlob.type || 'image/jpeg' };
  }

  return new Promise((resolve) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    const objectUrl = URL.createObjectURL(originalBlob);

    img.onload = () => {
      URL.revokeObjectURL(objectUrl);
      let { width, height } = img;
      if (width > MAX_DIMENSION || height > MAX_DIMENSION) {
        if (width >= height) {
          height = Math.round((height / width) * MAX_DIMENSION);
          width = MAX_DIMENSION;
        } else {
          width = Math.round((width / height) * MAX_DIMENSION);
          height = MAX_DIMENSION;
        }
      }

      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, width);
      canvas.height = Math.max(1, height);
      const ctx = canvas.getContext('2d');
      if (!ctx) {
        resolve({ blob: originalBlob, previewUri: uri, mimeType: originalBlob.type || 'image/jpeg' });
        return;
      }

      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      canvas.toBlob(
        (compressed) => {
          if (!compressed) {
            resolve({ blob: originalBlob, previewUri: uri, mimeType: originalBlob.type || 'image/jpeg' });
            return;
          }
          const previewUri = canvas.toDataURL('image/jpeg', JPEG_QUALITY);
          resolve({ blob: compressed, previewUri, mimeType: 'image/jpeg' });
        },
        'image/jpeg',
        JPEG_QUALITY,
      );
    };

    img.onerror = () => {
      URL.revokeObjectURL(objectUrl);
      resolve({ blob: originalBlob, previewUri: uri, mimeType: originalBlob.type || 'image/jpeg' });
    };

    img.src = objectUrl;
  });
}

async function processAsset(asset: ImagePicker.ImagePickerAsset, prefix: string): Promise<PickedImageResult> {
  try {
    const compressed = await compressWebImage(asset.uri);
    return {
      uri: compressed.previewUri,
      mimeType: compressed.mimeType,
      blob: compressed.blob,
      fileName: `${prefix}-${Date.now()}.jpg`,
    };
  } catch {
    return {
      uri: asset.uri,
      mimeType: asset.mimeType || 'image/jpeg',
      blob: null,
      fileName: `${prefix}-${Date.now()}.jpg`,
    };
  }
}

export async function pickImageFromGallery(prefix = 'product'): Promise<PickedImageResult | null> {
  const res = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: ['images'],
    quality: JPEG_QUALITY,
  });
  if (res.canceled || !res.assets[0]) return null;
  return processAsset(res.assets[0], prefix);
}

export async function captureImageFromCamera(prefix = 'product'): Promise<PickedImageResult | null> {
  const res = await ImagePicker.launchCameraAsync({
    mediaTypes: ['images'],
    quality: JPEG_QUALITY,
  });
  if (res.canceled || !res.assets[0]) return null;
  return processAsset(res.assets[0], prefix);
}
