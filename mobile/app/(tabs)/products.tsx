import React, { useCallback, useDeferredValue, useEffect, useMemo, useState } from 'react';
import {
  FlatList,
  Image,
  KeyboardAvoidingView,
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
import { generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { AppButton } from '@/components/AppButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SkeletonCard } from '@/components/SkeletonCard';
import { useResponsive } from '@/utils/responsive';
import { captureImageFromCamera, pickImageFromGallery } from '@/utils/imageHelper';
import {
  formatManilaDateTime,
  formatMoney,
  glassCard,
  glassCardDark,
  glassInput,
  glassModal,
  glassPill,
  glassPillActive,
  nowIso,
  theme,
} from '@/theme';
import { PRODUCT_CATEGORIES, type Product, type ProductVariant } from '@/types/models';

type ProductWithVariants = Product & { variants: ProductVariant[] };

export default function ProductsScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const [loading, setLoading] = useState(true);
  const [products, setProducts] = useState<ProductWithVariants[]>([]);
  const [search, setSearch] = useState('');
  const [activeCategory, setActiveCategory] = useState<string>('All');

  // Form modal
  const [modalOpen, setModalOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [editingProduct, setEditingProduct] = useState<ProductWithVariants | null>(null);
  const [name, setName] = useState('');
  const [category, setCategory] = useState<string>('');
  const [description, setDescription] = useState('');
  const [costPrice, setCostPrice] = useState('');
  const [imageUrlInput, setImageUrlInput] = useState('');
  const [pickedUri, setPickedUri] = useState<string | null>(null);
  const [pickedMime, setPickedMime] = useState('image/jpeg');
  const [pickedBlob, setPickedBlob] = useState<Blob | null>(null);
  const [pickedFileName, setPickedFileName] = useState('product.jpg');
  const [variants, setVariants] = useState<Array<{ id?: string; name: string; price: string }>>([
    { name: 'Regular', price: '' },
  ]);

  // Details & delete confirmation
  const [detailProduct, setDetailProduct] = useState<ProductWithVariants | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<ProductWithVariants | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [lastSavedName, setLastSavedName] = useState<string | null>(null);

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
    const combined = prods
      .sort((a, b) => a.name.localeCompare(b.name))
      .map((p) => ({
        ...p,
        variants: (varMap.get(p.id) ?? []).sort((a, b) => a.sort_order - b.sort_order),
      }));
    setProducts(combined);
    setLoading(false);
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const deferredSearch = useDeferredValue(search);
  const filtered = useMemo(() => {
    const q = deferredSearch.trim().toLowerCase();
    return products.filter((p) => {
      if (activeCategory !== 'All' && (p.category || 'Other') !== activeCategory) {
        return false;
      }
      if (!q) return true;
      return (
        p.name.toLowerCase().includes(q) ||
        (p.description ?? '').toLowerCase().includes(q) ||
        (p.category ?? '').toLowerCase().includes(q) ||
        p.variants.some((v) => v.name.toLowerCase().includes(q))
      );
    });
  }, [products, deferredSearch, activeCategory]);

  const resetForm = () => {
    setEditingProduct(null);
    setName('');
    setCategory('');
    setDescription('');
    setCostPrice('');
    setImageUrlInput('');
    setPickedUri(null);
    setPickedBlob(null);
    setPickedMime('image/jpeg');
    setPickedFileName('product.jpg');
    setVariants([{ name: 'Regular', price: '' }]);
  };

  const openEdit = (p: ProductWithVariants) => {
    setDetailProduct(null);
    setEditingProduct(p);
    setName(p.name);
    setCategory(p.category ?? '');
    setDescription(p.description ?? '');
    setCostPrice(p.cost_price !== null && p.cost_price !== undefined ? String(p.cost_price) : '');
    setImageUrlInput(p.image_url ?? '');
    setPickedUri(null);
    setPickedBlob(null);
    setVariants(
      p.variants.length > 0
        ? p.variants.map((v) => ({ id: v.id, name: v.name, price: String(v.price) }))
        : [{ name: 'Regular', price: '' }],
    );
    setModalOpen(true);
  };

  const handleGallery = async () => {
    const res = await pickImageFromGallery('product');
    if (res) {
      setPickedUri(res.uri);
      setPickedMime(res.mimeType);
      setPickedBlob(res.blob);
      setPickedFileName(res.fileName);
    }
  };

  const handleCamera = async () => {
    const res = await captureImageFromCamera('product');
    if (res) {
      setPickedUri(res.uri);
      setPickedMime(res.mimeType);
      setPickedBlob(res.blob);
      setPickedFileName(res.fileName);
    }
  };

  const saveProduct = async (addAnother: boolean) => {
    const validVars = variants.filter((v) => v.name.trim() && Number(v.price) >= 0 && v.price !== '');
    if (!name.trim() || validVars.length === 0 || saving) return;

    setSaving(true);
    try {
      const ts = nowIso();
      const isEditing = Boolean(editingProduct);
      const productId = editingProduct?.id ?? generateUuid();
      const parsedCost =
        costPrice.trim() !== '' && Number.isFinite(Number(costPrice))
          ? Math.max(0, Math.round(Number(costPrice) * 100) / 100)
          : null;

      const product: Product = {
        id: productId,
        slug: editingProduct?.slug,
        name: name.trim(),
        category: category.trim() || null,
        description: description.trim() || null,
        cost_price: parsedCost,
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
        await localDb.enqueueUpload({
          id: generateUuid(),
          entity: 'products',
          record_id: productId,
          field: 'image_url',
          folder: 'products',
          file_name: pickedFileName,
          mime_type: pickedMime,
          blob: pickedBlob,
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

      const savedTitle = product.name;
      resetForm();
      if (!isEditing) {
        setLastSavedName(savedTitle);
      }
      if (!addAnother || isEditing) {
        setModalOpen(false);
      }
      notifyLocalChange();
    } finally {
      setSaving(false);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const ts = nowIso();
      await localDb.put('products', { ...deleteTarget, deleted_at: ts, updated_at: ts, _pending: true });
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'products',
        action: 'delete',
        record_id: deleteTarget.id,
        updated_at: ts,
        data: { id: deleteTarget.id, deleted_at: ts },
      });
      setDeleteTarget(null);
      setDetailProduct(null);
      notifyLocalChange();
    } finally {
      setDeleting(false);
    }
  };

  const previewUri = pickedUri || imageUrlInput.trim() || editingProduct?.local_image_uri || null;

  const renderProductCard = useCallback(
    ({ item: p }: { item: ProductWithVariants }) => {
      const img = p.local_image_uri || p.image_url;
      return (
        <Pressable onPress={() => setDetailProduct(p)} style={styles.card}>
          {img ? (
            <Image source={{ uri: img }} style={styles.photo} />
          ) : (
            <View style={[styles.photo, styles.photoPlaceholder]}>
              <Ionicons name="cafe-outline" size={24} color={theme.ink} />
            </View>
          )}
          <View style={{ flex: 1 }}>
            <View style={styles.rowGap}>
              <Text style={styles.name}>{p.name}</Text>
              {p.category ? <Text style={styles.catBadge}>{p.category}</Text> : null}
              {p._pending ? <Text style={styles.pending}>Pending</Text> : null}
            </View>
            {p.description ? (
              <Text style={styles.desc} numberOfLines={2}>
                {p.description}
              </Text>
            ) : null}
            <View style={styles.varList}>
              {p.variants.map((v) => (
                <Text key={v.id} style={styles.varText}>
                  {v.name}: <Text style={styles.varPrice}>{formatMoney(v.price)}</Text>
                </Text>
              ))}
            </View>
            {p.cost_price !== null && p.cost_price !== undefined ? (
              <Text style={styles.costMeta}>Cost: {formatMoney(p.cost_price)}</Text>
            ) : null}
          </View>
          <View style={styles.actions}>
            <AppButton
              icon="create-outline"
              variant="icon"
              iconColor={theme.ink}
              onPress={() => openEdit(p)}
              accessibilityLabel={`Edit ${p.name}`}
            />
            <AppButton
              icon="trash-outline"
              variant="icon"
              iconColor={theme.danger}
              onPress={() => setDeleteTarget(p)}
              accessibilityLabel={`Delete ${p.name}`}
            />
          </View>
        </Pressable>
      );
    },
    [],
  );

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
              accessibilityRole="button"
              accessibilityLabel="Add product"
            >
              <Ionicons name="add" size={18} color="#FFFFFF" />
              <Text style={styles.addBtnText}>Add</Text>
            </Pressable>
          }
        />

        {/* Search & Category Filter */}
        <View style={[styles.filterWrap, contentStyle]}>
          {lastSavedName ? (
            <View style={styles.successBanner}>
              <View style={{ flex: 1 }}>
                <Text style={styles.successTitle}>Saved &ldquo;{lastSavedName}&rdquo;</Text>
                <Text style={styles.successSub}>Ready to add another menu item.</Text>
              </View>
              <AppButton
                label="+ Add New"
                compact
                onPress={() => {
                  resetForm();
                  setLastSavedName(null);
                  setModalOpen(true);
                }}
              />
              <AppButton
                icon="close"
                variant="icon"
                onPress={() => setLastSavedName(null)}
                accessibilityLabel="Dismiss saved banner"
              />
            </View>
          ) : null}
          <TextInput
            value={search}
            onChangeText={setSearch}
            placeholder="Search products, variants, categories..."
            placeholderTextColor={theme.muted}
            style={styles.searchInput}
          />
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.catScroll}>
            {(['All', ...PRODUCT_CATEGORIES] as const).map((cat) => (
              <Pressable
                key={cat}
                onPress={() => setActiveCategory(cat)}
                style={[styles.filterChip, activeCategory === cat && styles.filterChipActive]}
              >
                <Text style={[styles.filterText, activeCategory === cat && styles.filterTextActive]}>
                  {cat}
                </Text>
              </Pressable>
            ))}
          </ScrollView>
        </View>

        <FlatList
          data={filtered}
          keyExtractor={(item) => item.id}
          renderItem={renderProductCard}
          initialNumToRender={10}
          maxToRenderPerBatch={8}
          windowSize={5}
          removeClippedSubviews={Platform.OS !== 'web'}
          contentContainerStyle={[styles.body, contentStyle]}
          refreshControl={
            <RefreshControl
              refreshing={status === 'syncing'}
              onRefresh={triggerSync}
              tintColor={theme.primary}
            />
          }
          ListEmptyComponent={
            loading ? (
              <SkeletonCard count={4} />
            ) : (
              <Text style={styles.empty}>
                {search || activeCategory !== 'All'
                  ? 'No products match your search/filter.'
                  : 'No products yet. Tap + Add to build your menu offline.'}
              </Text>
            )
          }
        />

        {/* Product Details Modal */}
        <Modal
          visible={Boolean(detailProduct)}
          transparent
          animationType="fade"
          onRequestClose={() => setDetailProduct(null)}
        >
          <View style={styles.modalBg}>
            <View style={[styles.modalCard, { margin: 18 }]}>
              {detailProduct ? (
                <>
                  <View style={styles.headerBetween}>
                    <Text style={styles.modalTitle}>{detailProduct.name}</Text>
                    <AppButton
                      icon="close"
                      variant="icon"
                      onPress={() => setDetailProduct(null)}
                      accessibilityLabel="Close details"
                    />
                  </View>

                  {(detailProduct.local_image_uri || detailProduct.image_url) ? (
                    <Image
                      source={{ uri: (detailProduct.local_image_uri || detailProduct.image_url) as string }}
                      style={styles.detailPhoto}
                    />
                  ) : null}

                  <View style={styles.rowGap}>
                    {detailProduct.category ? (
                      <Text style={styles.catBadge}>{detailProduct.category}</Text>
                    ) : null}
                    <Text style={styles.pending}>
                      {detailProduct._pending ? 'Pending Sync' : 'Synced'}
                    </Text>
                  </View>

                  {detailProduct.description ? (
                    <Text style={styles.detailDesc}>{detailProduct.description}</Text>
                  ) : null}

                  <View style={styles.detailBox}>
                    <Text style={styles.sectionLbl}>Selling Prices (₱)</Text>
                    {detailProduct.variants.map((v) => {
                      const cost = Number(detailProduct.cost_price ?? 0);
                      const margin = cost > 0 ? Number(v.price) - cost : null;
                      return (
                        <Text key={v.id} style={styles.detailLine}>
                          {v.name}: <Text style={{ fontWeight: '700' }}>{formatMoney(v.price)}</Text>
                          {margin !== null ? `  (margin ${formatMoney(margin)})` : ''}
                        </Text>
                      );
                    })}
                    {detailProduct.cost_price !== null && detailProduct.cost_price !== undefined ? (
                      <Text style={styles.detailMeta}>
                        Cost Price: {formatMoney(detailProduct.cost_price)}
                      </Text>
                    ) : null}
                  </View>

                  <Text style={styles.detailMeta}>
                    Created (Asia/Manila): {formatManilaDateTime(detailProduct.created_at)}
                  </Text>
                  <Text style={styles.detailMeta}>
                    Updated (Asia/Manila): {formatManilaDateTime(detailProduct.updated_at)}
                  </Text>

                  <View style={styles.modalBtns}>
                    <AppButton
                      label="Delete"
                      variant="destructive"
                      icon="trash-outline"
                      onPress={() => setDeleteTarget(detailProduct)}
                    />
                    <AppButton
                      label="Edit"
                      icon="create-outline"
                      onPress={() => openEdit(detailProduct)}
                    />
                  </View>
                </>
              ) : null}
            </View>
          </View>
        </Modal>

        {/* Add / Edit Product Modal */}
        <Modal
          visible={modalOpen}
          transparent
          animationType="slide"
          onRequestClose={() => {
            resetForm();
            setModalOpen(false);
          }}
        >
          <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
            style={styles.modalBg}
          >
            <ScrollView contentContainerStyle={styles.modalScroll} keyboardShouldPersistTaps="handled">
              <View style={styles.modalCard}>
                <Text style={styles.modalTitle}>
                  {editingProduct ? 'Edit Menu Product' : 'Add Menu Product'}
                </Text>

                <TextInput
                  value={name}
                  onChangeText={setName}
                  placeholder="Product Name *"
                  placeholderTextColor={theme.muted}
                  style={styles.input}
                />

                <Text style={styles.sectionLbl}>Category</Text>
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
                  {PRODUCT_CATEGORIES.map((cat) => (
                    <Pressable
                      key={cat}
                      onPress={() => setCategory(category === cat ? '' : cat)}
                      style={[styles.filterChip, category === cat && styles.filterChipActive]}
                    >
                      <Text style={[styles.filterText, category === cat && styles.filterTextActive]}>
                        {cat}
                      </Text>
                    </Pressable>
                  ))}
                </ScrollView>

                <TextInput
                  value={description}
                  onChangeText={setDescription}
                  placeholder="Description (optional)"
                  placeholderTextColor={theme.muted}
                  style={styles.input}
                />
                <TextInput
                  value={costPrice}
                  onChangeText={setCostPrice}
                  placeholder="Cost Price in ₱ (optional)"
                  keyboardType="decimal-pad"
                  placeholderTextColor={theme.muted}
                  style={styles.input}
                />

                {/* Image Preview + Gallery / Camera */}
                {previewUri ? (
                  <View style={styles.previewWrap}>
                    <Image source={{ uri: previewUri }} style={styles.previewImg} />
                    <AppButton
                      icon="close"
                      variant="icon"
                      onPress={() => {
                        setPickedUri(null);
                        setPickedBlob(null);
                        setImageUrlInput('');
                      }}
                      style={styles.clearPhotoBtn}
                      accessibilityLabel="Remove image"
                    />
                  </View>
                ) : null}

                <View style={styles.photoBtnRow}>
                  <View style={{ flex: 1 }}>
                    <AppButton
                      label="Gallery"
                      variant="outline"
                      icon="images-outline"
                      compact
                      fullWidth
                      onPress={handleGallery}
                    />
                  </View>
                  <View style={{ flex: 1 }}>
                    <AppButton
                      label="Camera"
                      variant="outline"
                      icon="camera-outline"
                      compact
                      fullWidth
                      onPress={handleCamera}
                    />
                  </View>
                </View>

                <TextInput
                  value={imageUrlInput}
                  onChangeText={setImageUrlInput}
                  placeholder="Or paste image URL (optional)"
                  placeholderTextColor={theme.muted}
                  style={styles.input}
                />

                <Text style={styles.sectionLbl}>Sizes / Variants &amp; Selling Price (₱)</Text>
                {variants.map((v, idx) => (
                  <View key={v.id ?? idx} style={styles.varRow}>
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
                      <AppButton
                        icon="close-circle"
                        variant="icon"
                        iconColor={theme.danger}
                        onPress={() => setVariants(variants.filter((_, i) => i !== idx))}
                        accessibilityLabel="Remove variant"
                      />
                    ) : null}
                  </View>
                ))}
                <AppButton
                  label="+ Add Another Variant"
                  variant="ghost"
                  compact
                  onPress={() => setVariants([...variants, { name: '', price: '' }])}
                  style={{ alignSelf: 'flex-start' }}
                />

                <View style={styles.modalBtns}>
                  <AppButton
                    label="Cancel"
                    variant="outline"
                    disabled={saving}
                    onPress={() => {
                      resetForm();
                      setModalOpen(false);
                    }}
                  />
                  {!editingProduct ? (
                    <AppButton
                      label="Save & Add"
                      variant="secondary"
                      loading={saving}
                      onPress={() => saveProduct(true)}
                    />
                  ) : null}
                  <AppButton
                    label={editingProduct ? 'Save Changes' : 'Save'}
                    loading={saving}
                    onPress={() => saveProduct(false)}
                  />
                </View>
              </View>
            </ScrollView>
          </KeyboardAvoidingView>
        </Modal>

        <ConfirmDialog
          visible={Boolean(deleteTarget)}
          title="Delete Product?"
          message={`Are you sure you want to delete "${deleteTarget?.name ?? ''}"? Past orders will keep their original price snapshots.`}
          confirmLabel="Delete"
          destructive
          loading={deleting}
          onConfirm={confirmDelete}
          onCancel={() => setDeleteTarget(null)}
        />
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 14, paddingVertical: 8, minHeight: 38 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '600' },
  filterWrap: { paddingHorizontal: 16, gap: 8, paddingBottom: 6 },
  successBanner: {
    ...glassCard,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    padding: 12,
    borderColor: 'rgba(74, 222, 128, 0.35)',
    backgroundColor: 'rgba(20, 83, 45, 0.38)',
  },
  successTitle: { fontSize: 13, fontWeight: '700', color: theme.success },
  successSub: { fontSize: 11, color: theme.muted, marginTop: 1 },
  searchInput: { ...glassCard, borderRadius: 999, paddingHorizontal: 16, paddingVertical: 11, fontSize: 14, color: theme.ink },
  catScroll: { gap: 6, paddingVertical: 2 },
  filterChip: { ...glassPill, paddingHorizontal: 13, paddingVertical: 7 },
  filterChipActive: { ...glassPillActive },
  filterText: { fontSize: 12, fontWeight: '600', color: theme.muted },
  filterTextActive: { color: '#FFFFFF' },
  body: { padding: 16, gap: 12, paddingBottom: 108 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { ...glassCard, flexDirection: 'row', alignItems: 'flex-start', gap: 12, padding: 14, marginBottom: 10 },
  photo: { width: 64, height: 64, borderRadius: 16, backgroundColor: theme.surfaceAlt },
  photoPlaceholder: { alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(10, 10, 12, 0.06)' },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  headerBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  catBadge: { fontSize: 10, fontWeight: '600', color: theme.accent, backgroundColor: theme.accentSoft, paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  desc: { fontSize: 11, color: theme.muted, marginTop: 2 },
  varList: { marginTop: 6, gap: 2 },
  varText: { fontSize: 12, color: theme.muted },
  varPrice: { fontWeight: '700', color: theme.ink },
  costMeta: { fontSize: 11, color: theme.muted, marginTop: 4 },
  actions: { flexDirection: 'column', gap: 6 },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.45)', justifyContent: 'center' },
  modalScroll: { padding: 18, justifyContent: 'center', flexGrow: 1 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  detailPhoto: { width: '100%', height: 180, borderRadius: 18, backgroundColor: theme.surfaceAlt },
  detailDesc: { fontSize: 13, color: theme.ink, lineHeight: 19 },
  detailBox: { backgroundColor: 'rgba(30, 58, 138, 0.22)', borderRadius: 16, padding: 12, gap: 4, borderWidth: 1, borderColor: 'rgba(191, 219, 254, 0.14)' },
  detailLine: { fontSize: 13, color: theme.ink },
  detailMeta: { fontSize: 11, color: theme.muted },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  previewWrap: { position: 'relative', borderRadius: 16, overflow: 'hidden' },
  previewImg: { width: '100%', height: 150, borderRadius: 16, backgroundColor: theme.surfaceAlt },
  clearPhotoBtn: { position: 'absolute', top: 8, right: 8, backgroundColor: 'rgba(10,18,36,0.82)' },
  photoBtnRow: { flexDirection: 'row', gap: 8 },
  sectionLbl: { fontSize: 12, fontWeight: '600', color: theme.ink, marginTop: 4 },
  varRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 8, marginTop: 10, flexWrap: 'wrap' },
});
