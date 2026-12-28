import React, { useCallback, useEffect, useState } from 'react';
import {
  Image,
  Modal,
  Platform,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import * as ImagePicker from 'expo-image-picker';
import { generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { formatMoney, nowIso, theme } from '@/theme';
import type { Product, ProductVariant } from '@/types/models';

export default function ProductsScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const [products, setProducts] = useState<Array<Product & { variants: ProductVariant[] }>>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [imageUrlInput, setImageUrlInput] = useState('');
  const [pickedUri, setPickedUri] = useState<string | null>(null);
  const [pickedMime, setPickedMime] = useState('image/jpeg');
  const [variants, setVariants] = useState<Array<{ name: string; price: string }>>([
    { name: 'Regular', price: '' },
  ]);

  const load = useCallback(async () => {
    const [prods, vars] = await Promise.all([
      localDb.list<Product>('products'),
      localDb.list<ProductVariant>('product_variants'),
    ]);
    const varMap = new Map<string, ProductVariant[]>();
    vars.forEach((v) => {
      const list = varMap.get(v.product_id) ?? [];
      list.push(v);
      varMap.set(v.product_id, list);
    });
    setProducts(
      prods
        .sort((a, b) => a.name.localeCompare(b.name))
        .map((p) => ({
          ...p,
          variants: (varMap.get(p.id) ?? []).sort((a, b) => a.sort_order - b.sort_order),
        })),
    );
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const resetForm = () => {
    setName('');
    setDescription('');
    setImageUrlInput('');
    setPickedUri(null);
    setVariants([{ name: 'Regular', price: '' }]);
  };

  const pickPhoto = async () => {
    const res = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      quality: 0.78,
    });
    if (!res.canceled && res.assets[0]) {
      setPickedUri(res.assets[0].uri);
      setPickedMime(res.assets[0].mimeType || 'image/jpeg');
    }
  };

  const saveProduct = async (addAnother: boolean) => {
    const validVars = variants.filter((v) => v.name.trim() && Number(v.price) >= 0 && v.price !== '');
    if (!name.trim() || validVars.length === 0) return;

    const ts = nowIso();
    const productId = generateUuid();
    const product: Product = {
      id: productId,
      name: name.trim(),
      description: description.trim() || null,
      image_url: imageUrlInput.trim() || null,
      local_image_uri: pickedUri,
      is_available: true,
      is_archived: false,
      created_at: ts,
      updated_at: ts,
      deleted_at: null,
      _pending: true,
    };

    await localDb.put('products', product);

    if (pickedUri) {
      let blob: Blob | null = null;
      if (Platform.OS === 'web') {
        try {
          blob = await (await fetch(pickedUri)).blob();
        } catch {
          blob = null;
        }
      }
      await localDb.enqueueUpload({
        id: generateUuid(),
        entity: 'products',
        record_id: productId,
        field: 'image_url',
        folder: 'products',
        file_name: `product-${Date.now()}.jpg`,
        mime_type: pickedMime,
        blob,
        local_uri: pickedUri,
      });
    }

    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'products',
      action: 'create',
      record_id: productId,
      updated_at: ts,
      data: product,
    });

    for (let i = 0; i < validVars.length; i++) {
      const v = validVars[i];
      const variantRecord: ProductVariant = {
        id: generateUuid(),
        product_id: productId,
        name: v.name.trim(),
        price: Math.round(Number(v.price) * 100) / 100,
        is_available: true,
        sort_order: i + 1,
        created_at: ts,
        updated_at: ts,
        deleted_at: null,
        _pending: true,
      };
      await localDb.put('product_variants', variantRecord);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'product_variants',
        action: 'create',
        record_id: variantRecord.id,
        updated_at: ts,
        data: variantRecord,
      });
    }

    resetForm();
    if (!addAnother) {
      setModalOpen(false);
    }
    notifyLocalChange();
  };

  const softDelete = async (p: Product) => {
    const ts = nowIso();
    await localDb.put('products', { ...p, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'products',
      action: 'delete',
      record_id: p.id,
      updated_at: ts,
      data: { id: p.id, deleted_at: ts },
    });
    notifyLocalChange();
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScreenHeader
        title="Products"
        subtitle={`${products.length} menu item(s)`}
        right={
          <Pressable
            onPress={() => {
              resetForm();
              setModalOpen(true);
            }}
            style={styles.addBtn}
          >
            <Ionicons name="add" size={18} color="#FFFFFF" />
            <Text style={styles.addBtnText}>Add</Text>
          </Pressable>
        }
      />

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={status === 'syncing'} onRefresh={triggerSync} tintColor={theme.primary} />}
      >
        {products.length === 0 ? (
          <Text style={styles.empty}>No products yet. Tap + Add to build your menu offline.</Text>
        ) : (
          products.map((p) => {
            const img = p.image_url || p.local_image_uri;
            return (
              <View key={p.id} style={styles.card}>
                {img ? (
                  <Image source={{ uri: img }} style={styles.photo} />
                ) : (
                  <View style={[styles.photo, styles.photoPlaceholder]}>
                    <Ionicons name="cafe-outline" size={24} color={theme.primary} />
                  </View>
                )}
                <View style={{ flex: 1 }}>
                  <View style={styles.rowGap}>
                    <Text style={styles.name}>{p.name}</Text>
                    {p._pending ? <Text style={styles.pending}>Pending</Text> : null}
                  </View>
                  {p.description ? <Text style={styles.desc} numberOfLines={2}>{p.description}</Text> : null}
                  <View style={styles.varList}>
                    {p.variants.map((v) => (
                      <Text key={v.id} style={styles.varText}>
                        {v.name}: <Text style={styles.varPrice}>{formatMoney(v.price)}</Text>
                      </Text>
                    ))}
                  </View>
                </View>
                <Pressable onPress={() => softDelete(p)} style={styles.trash}>
                  <Ionicons name="trash-outline" size={18} color={theme.danger} />
                </Pressable>
              </View>
            );
          })
        )}
      </ScrollView>

      <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
        <View style={styles.modalBg}>
          <ScrollView contentContainerStyle={styles.modalScroll}>
            <View style={styles.modalCard}>
              <Text style={styles.modalTitle}>Add Menu Product</Text>
              <TextInput value={name} onChangeText={setName} placeholder="Product Name *" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={description} onChangeText={setDescription} placeholder="Description (optional)" placeholderTextColor={theme.muted} style={styles.input} />

              <Pressable onPress={pickPhoto} style={styles.uploadBtn}>
                <Ionicons name="image-outline" size={18} color={theme.primary} />
                <Text style={styles.uploadText}>
                  {pickedUri ? 'Photo selected (uploads when online)' : 'Upload Photo (up to 10 MB)'}
                </Text>
              </Pressable>

              <TextInput value={imageUrlInput} onChangeText={setImageUrlInput} placeholder="Or paste image URL (optional)" placeholderTextColor={theme.muted} style={styles.input} />

              <Text style={styles.sectionLbl}>Sizes / Variants</Text>
              {variants.map((v, idx) => (
                <View key={idx} style={styles.varRow}>
                  <TextInput
                    value={v.name}
                    onChangeText={(val) => {
                      const next = [...variants];
                      next[idx].name = val;
                      setVariants(next);
                    }}
                    placeholder="Size / Box"
                    placeholderTextColor={theme.muted}
                    style={[styles.input, { flex: 1.4 }]}
                  />
                  <TextInput
                    value={v.price}
                    onChangeText={(val) => {
                      const next = [...variants];
                      next[idx].price = val;
                      setVariants(next);
                    }}
                    placeholder="₱ Price"
                    keyboardType="decimal-pad"
                    placeholderTextColor={theme.muted}
                    style={[styles.input, { flex: 1 }]}
                  />
                  {variants.length > 1 ? (
                    <Pressable onPress={() => setVariants(variants.filter((_, i) => i !== idx))}>
                      <Ionicons name="close-circle" size={22} color={theme.danger} />
                    </Pressable>
                  ) : null}
                </View>
              ))}
              <Pressable
                onPress={() => setVariants([...variants, { name: '', price: '' }])}
                style={styles.addVarBtn}
              >
                <Text style={styles.addVarText}>+ Add Another Variant</Text>
              </Pressable>

              <View style={styles.modalBtns}>
                <Pressable onPress={() => setModalOpen(false)} style={styles.cancelBtn}>
                  <Text style={styles.cancelText}>Cancel</Text>
                </Pressable>
                <Pressable onPress={() => saveProduct(true)} style={styles.secondaryBtn}>
                  <Text style={styles.secondaryText}>Save &amp; Add</Text>
                </Pressable>
                <Pressable onPress={() => saveProduct(false)} style={styles.saveBtn}>
                  <Text style={styles.saveText}>Save</Text>
                </Pressable>
              </View>
            </View>
          </ScrollView>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: theme.bg },
  addBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: theme.primary, paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '700' },
  body: { padding: 14, gap: 10, paddingBottom: 32 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, backgroundColor: theme.surface, borderRadius: 16, padding: 12, borderWidth: 1, borderColor: theme.border },
  photo: { width: 64, height: 64, borderRadius: 12, backgroundColor: theme.surfaceAlt },
  photoPlaceholder: { alignItems: 'center', justifyContent: 'center', backgroundColor: theme.primarySoft },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 6 },
  desc: { fontSize: 11, color: theme.muted, marginTop: 2 },
  varList: { marginTop: 6, gap: 2 },
  varText: { fontSize: 12, color: theme.muted },
  varPrice: { fontWeight: '700', color: theme.primary },
  trash: { padding: 6 },
  modalBg: { flex: 1, backgroundColor: 'rgba(15,23,42,0.45)', justifyContent: 'center' },
  modalScroll: { padding: 18, justifyContent: 'center', flexGrow: 1 },
  modalCard: { backgroundColor: theme.surface, borderRadius: 20, padding: 20, gap: 10 },
  modalTitle: { fontSize: 18, fontWeight: '800', color: theme.ink },
  input: { borderWidth: 1, borderColor: theme.border, backgroundColor: theme.bg, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: theme.ink },
  uploadBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, borderRadius: 12, borderWidth: 1, borderStyle: 'dashed', borderColor: theme.primary, backgroundColor: theme.primarySoft },
  uploadText: { fontSize: 12, fontWeight: '700', color: theme.primary },
  sectionLbl: { fontSize: 12, fontWeight: '700', color: theme.ink, marginTop: 4 },
  varRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  addVarBtn: { alignSelf: 'flex-start', paddingVertical: 4 },
  addVarText: { fontSize: 12, fontWeight: '700', color: theme.primary },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 8, marginTop: 10, flexWrap: 'wrap' },
  cancelBtn: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 12, borderWidth: 1, borderColor: theme.border },
  cancelText: { fontWeight: '700', color: theme.muted, fontSize: 13 },
  secondaryBtn: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 12, backgroundColor: theme.primarySoft, borderWidth: 1, borderColor: theme.primaryBorder },
  secondaryText: { fontWeight: '700', color: theme.primary, fontSize: 13 },
  saveBtn: { paddingHorizontal: 18, paddingVertical: 10, borderRadius: 12, backgroundColor: theme.primary },
  saveText: { fontWeight: '700', color: '#FFFFFF', fontSize: 13 },
});
