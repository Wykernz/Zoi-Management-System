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
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { formatMoney, glassCard, glassCardDark, glassInput, glassModal, nowIso, theme } from '@/theme';
import type { Product, ProductVariant } from '@/types/models';

export default function ProductsScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const [products, setProducts] = useState<Array<Product & { variants: ProductVariant[] }>>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [editingProduct, setEditingProduct] = useState<(Product & { variants: ProductVariant[] }) | null>(null);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [imageUrlInput, setImageUrlInput] = useState('');
  const [pickedUri, setPickedUri] = useState<string | null>(null);
  const [pickedMime, setPickedMime] = useState('image/jpeg');
  const [variants, setVariants] = useState<Array<{ id?: string; name: string; price: string }>>([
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
    setEditingProduct(null);
    setName('');
    setDescription('');
    setImageUrlInput('');
    setPickedUri(null);
    setVariants([{ name: 'Regular', price: '' }]);
  };

  const openEdit = (p: Product & { variants: ProductVariant[] }) => {
    setEditingProduct(p);
    setName(p.name);
    setDescription(p.description ?? '');
    setImageUrlInput(p.image_url ?? '');
    setPickedUri(null);
    setVariants(
      p.variants.length > 0
        ? p.variants.map((v) => ({ id: v.id, name: v.name, price: String(v.price) }))
        : [{ name: 'Regular', price: '' }],
    );
    setModalOpen(true);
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
    const isEditing = Boolean(editingProduct);
    const productId = editingProduct?.id ?? generateUuid();
    const product: Product = {
      id: productId,
      slug: editingProduct?.slug,
      name: name.trim(),
      description: description.trim() || null,
      image_url: imageUrlInput.trim() || null,
      local_image_uri: pickedUri ?? editingProduct?.local_image_uri ?? null,
      is_available: editingProduct?.is_available ?? true,
      is_archived: editingProduct?.is_archived ?? false,
      created_at: editingProduct?.created_at ?? ts,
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
      action: isEditing ? 'update' : 'create',
      record_id: productId,
      updated_at: ts,
      data: product,
    });

    const keptIds = new Set<string>();
    for (let i = 0; i < validVars.length; i++) {
      const v = validVars[i];
      const existingVar = v.id
        ? editingProduct?.variants.find((ev) => ev.id === v.id)
        : undefined;
      const variantId = existingVar?.id ?? generateUuid();
      if (existingVar) keptIds.add(existingVar.id);

      const variantRecord: ProductVariant = {
        id: variantId,
        product_id: productId,
        name: v.name.trim(),
        price: Math.round(Number(v.price) * 100) / 100,
        is_available: existingVar?.is_available ?? true,
        sort_order: i + 1,
        created_at: existingVar?.created_at ?? ts,
        updated_at: ts,
        deleted_at: null,
        _pending: true,
      };
      await localDb.put('product_variants', variantRecord);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'product_variants',
        action: existingVar ? 'update' : 'create',
        record_id: variantRecord.id,
        updated_at: ts,
        data: variantRecord,
      });
    }

    if (editingProduct) {
      for (const oldVar of editingProduct.variants) {
        if (!keptIds.has(oldVar.id)) {
          await localDb.put('product_variants', {
            ...oldVar,
            deleted_at: ts,
            updated_at: ts,
            _pending: true,
          });
          await localDb.enqueueMutation({
            idempotency_key: generateUuid(),
            entity: 'product_variants',
            action: 'delete',
            record_id: oldVar.id,
            updated_at: ts,
            data: { id: oldVar.id, deleted_at: ts },
          });
        }
      }
    }

    resetForm();
    if (!addAnother || isEditing) {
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
    <LiquidBackdrop>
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
                <View style={styles.actions}>
                  <Pressable onPress={() => openEdit(p)} style={styles.iconBtn}>
                    <Ionicons name="create-outline" size={18} color={theme.primary} />
                  </Pressable>
                  <Pressable onPress={() => softDelete(p)} style={styles.iconBtn}>
                    <Ionicons name="trash-outline" size={18} color={theme.danger} />
                  </Pressable>
                </View>
              </View>
            );
          })
        )}
      </ScrollView>

      <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
        <View style={styles.modalBg}>
          <ScrollView contentContainerStyle={styles.modalScroll}>
            <View style={styles.modalCard}>
              <Text style={styles.modalTitle}>
                {editingProduct ? 'Edit Menu Product' : 'Add Menu Product'}
              </Text>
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
                      next[idx] = { ...next[idx], name: val };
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
                      next[idx] = { ...next[idx], price: val };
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
                <Pressable
                  onPress={() => {
                    resetForm();
                    setModalOpen(false);
                  }}
                  style={styles.cancelBtn}
                >
                  <Text style={styles.cancelText}>Cancel</Text>
                </Pressable>
                {!editingProduct ? (
                  <Pressable onPress={() => saveProduct(true)} style={styles.secondaryBtn}>
                    <Text style={styles.secondaryText}>Save &amp; Add</Text>
                  </Pressable>
                ) : null}
                <Pressable onPress={() => saveProduct(false)} style={styles.saveBtn}>
                  <Text style={styles.saveText}>{editingProduct ? 'Save Changes' : 'Save'}</Text>
                </Pressable>
              </View>
            </View>
          </ScrollView>
        </View>
      </Modal>
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 13, paddingVertical: 7 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '600' },
  body: { padding: 16, gap: 12, paddingBottom: 104 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { ...glassCard, flexDirection: 'row', alignItems: 'flex-start', gap: 12, padding: 14 },
  photo: { width: 64, height: 64, borderRadius: 16, backgroundColor: theme.surfaceAlt },
  photoPlaceholder: { alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(10, 10, 12, 0.06)' },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  desc: { fontSize: 11, color: theme.muted, marginTop: 2 },
  varList: { marginTop: 6, gap: 2 },
  varText: { fontSize: 12, color: theme.muted },
  varPrice: { fontWeight: '700', color: theme.ink },
  actions: { flexDirection: 'row', gap: 6 },
  iconBtn: { padding: 8, borderRadius: 999, backgroundColor: 'rgba(15, 23, 42, 0.06)' },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.42)', justifyContent: 'center' },
  modalScroll: { padding: 18, justifyContent: 'center', flexGrow: 1 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  uploadBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, borderRadius: 16, borderWidth: 1, borderStyle: 'dashed', borderColor: 'rgba(10, 10, 12, 0.3)', backgroundColor: 'rgba(255, 255, 255, 0.65)' },
  uploadText: { fontSize: 12, fontWeight: '600', color: theme.ink },
  sectionLbl: { fontSize: 12, fontWeight: '600', color: theme.ink, marginTop: 4 },
  varRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  addVarBtn: { alignSelf: 'flex-start', paddingVertical: 4 },
  addVarText: { fontSize: 12, fontWeight: '600', color: theme.accent },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 8, marginTop: 10, flexWrap: 'wrap' },
  cancelBtn: { paddingHorizontal: 15, paddingVertical: 10, borderRadius: 999, borderWidth: 1, borderColor: 'rgba(15, 23, 42, 0.12)', backgroundColor: 'rgba(255, 255, 255, 0.65)' },
  cancelText: { fontWeight: '600', color: theme.muted, fontSize: 13 },
  secondaryBtn: { paddingHorizontal: 15, paddingVertical: 10, borderRadius: 999, backgroundColor: 'rgba(10, 10, 12, 0.08)', borderWidth: 1, borderColor: 'rgba(10, 10, 12, 0.12)' },
  secondaryText: { fontWeight: '600', color: theme.ink, fontSize: 13 },
  saveBtn: { paddingHorizontal: 20, paddingVertical: 10, borderRadius: 999, backgroundColor: theme.primary },
  saveText: { fontWeight: '600', color: '#FFFFFF', fontSize: 13 },
});
