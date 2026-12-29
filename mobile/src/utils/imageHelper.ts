import * as FileSystem from 'expo-file-system';
import * as ImagePicker from 'expo-image-picker';
import { Alert } from 'react-native';

export interface PickedImageResult {
  uri: string;
  mimeType: string;
  blob: Blob | null;
  fileName: string;
}

const IMAGE_DIR = `${FileSystem.documentDirectory ?? ''}zoi_images/`;

async function persistLocally(sourceUri: string, prefix: string): Promise<{ uri: string; fileName: string }> {
  const fileName = `${prefix}-${Date.now()}-${Math.floor(Math.random() * 10000)}.jpg`;
  if (!FileSystem.documentDirectory) {
    return { uri: sourceUri, fileName };
  }

  try {
    const info = await FileSystem.getInfoAsync(IMAGE_DIR);
    if (!info.exists) {
      await FileSystem.makeDirectoryAsync(IMAGE_DIR, { intermediates: true });
    }
    const dest = `${IMAGE_DIR}${fileName}`;
    await FileSystem.copyAsync({ from: sourceUri, to: dest });
    return { uri: dest, fileName };
  } catch {
    return { uri: sourceUri, fileName };
  }
}

export async function pickImageFromGallery(prefix = 'product'): Promise<PickedImageResult | null> {
  const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!perm.granted) {
    Alert.alert('Permission Needed', 'Please allow photo library access to attach images.');
    return null;
  }

  const res = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: ['images'],
    quality: 0.78,
  });
  if (res.canceled || !res.assets[0]) return null;

  const asset = res.assets[0];
  const saved = await persistLocally(asset.uri, prefix);
  return {
    uri: saved.uri,
    mimeType: asset.mimeType || 'image/jpeg',
    blob: null,
    fileName: saved.fileName,
  };
}

export async function captureImageFromCamera(prefix = 'product'): Promise<PickedImageResult | null> {
  const perm = await ImagePicker.requestCameraPermissionsAsync();
  if (!perm.granted) {
    Alert.alert('Permission Needed', 'Please allow camera access to capture photos.');
    return null;
  }

  const res = await ImagePicker.launchCameraAsync({
    mediaTypes: ['images'],
    quality: 0.78,
  });
  if (res.canceled || !res.assets[0]) return null;

  const asset = res.assets[0];
  const saved = await persistLocally(asset.uri, prefix);
  return {
    uri: saved.uri,
    mimeType: asset.mimeType || 'image/jpeg',
    blob: null,
    fileName: saved.fileName,
  };
}
