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
import { hapticLight } from '@/utils/haptics';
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

const ProductRow = React.memo(function ProductRow({
  product,
  onSelect,
  onEdit,
  onDelete,
}: {
  product: ProductWithVariants;
  onSelect: (p: ProductWithVariants) => void;
  onEdit: (p: ProductWithVariants) => void;
  onDelete: (p: ProductWithVariants) => void;
}) {
  const img = product.local_image_uri || product.image_url;
  return (
    <Pressable onPress={() => onSelect(product)} style={styles.card}>
      {img ? (
        <Image source={{ uri: img }} style={styles.photo} />
      ) : (
        <View style={[styles.photo, styles.photoPlaceholder]}>
          <Ionicons name="cafe-outline" size={24} color={theme.ink} />
        </View>
      )}
      <View style={{ flex: 1 }}>
        <View style={styles.rowGap}>
          <Text style={styles.name}>{product.name}</Text>
          {product.category ? <Text style={styles.catBadge}>{product.category}</Text> : null}
          {product._pending ? <Text style={styles.pending}>Saved offline</Text> : null}
        </View>
        {product.description ? (
          <Text style={styles.desc} numberOfLines={2}>
            {product.description}
          </Text>
        ) : null}
        <View style={styles.varList}>
          {product.variants.map((v) => (
            <Text key={v.id} style={styles.varText}>
              {v.name}: <Text style={styles.varPrice}>{formatMoney(v.price)}</Text>
            </Text>
          ))}
        </View>
      </View>
      <View style={styles.actions}>
        <AppButton
          icon="create-outline"
          variant="icon"
          iconColor={theme.ink}
          onPress={() => onEdit(product)}
          accessibilityLabel={`Edit ${product.name}`}
        />
        <AppButton
          icon="trash-outline"
          variant="icon"
          iconColor={theme.danger}
          onPress={() => onDelete(product)}
          accessibilityLabel={`Delete ${product.name}`}
        />
      </View>
    </Pressable>
  );
});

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
  const [existingImageUrl, setExistingImageUrl] = useState<string | null>(null);
  const [existingLocalUri, setExistingLocalUri] = useState<string | null>(null);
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

  // Editable & addable categories
  const [customCategories, setCustomCategories] = useState<string[]>([...PRODUCT_CATEGORIES]);
  const [manageCatsOpen, setManageCatsOpen] = useState(false);
  const [newCatName, setNewCatName] = useState('');
  const [editingCatOld, setEditingCatOld] = useState<string | null>(null);
  const [editingCatValue, setEditingCatValue] = useState('');

  const persistCategories = useCallback(async (next: string[]) => {
    const seen = new Set<string>();
    const cleaned: string[] = [];
    for (const raw of next) {
      const t = raw.trim();
      if (!t) continue;
      const key = t.toLowerCase();
      if (seen.has(key)) continue;
      seen.add(key);
      cleaned.push(t);
    }
    setCustomCategories(cleaned);
    await localDb.setMeta('custom_categories_v1', JSON.stringify(cleaned));
  }, []);

  const availableCategories = useMemo(() => {
    const seen = new Set<string>();
    const merged: string[] = [];
    for (const c of customCategories) {
      const key = c.trim().toLowerCase();
      if (key && !seen.has(key)) {
        seen.add(key);
        merged.push(c.trim());
      }
    }
    for (const p of products) {
      const c = (p.category ?? '').trim();
      const key = c.toLowerCase();
      if (key && !seen.has(key)) {
        seen.add(key);
        merged.push(c);
      }
    }
    return merged;
  }, [customCategories, products]);

  const load = useCallback(async () => {
    const [prods, vars, savedCatsRaw] = await Promise.all([
      localDb.list<Product>('products'),
      localDb.list<ProductVariant>('product_variants'),
      localDb.getMeta('custom_categories_v1').catch(() => null),
    ]);
    if (savedCatsRaw) {
      try {
        const parsed = JSON.parse(savedCatsRaw);
        if (Array.isArray(parsed) && parsed.length > 0) {
          setCustomCategories(parsed.filter((x): x is string => typeof x === 'string' && x.trim().length > 0));
        }
      } catch {
        // Keep defaults if stored JSON is malformed
      }
    }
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
    setExistingImageUrl(null);
    setExistingLocalUri(null);
    setPickedUri(null);
    setPickedBlob(null);
    setPickedMime('image/jpeg');
    setPickedFileName('product.jpg');
    setVariants([{ name: 'Regular', price: '' }]);
  };

  const openEdit = useCallback((p: ProductWithVariants) => {
    setDetailProduct(null);
    setEditingProduct(p);
    setName(p.name);
    setCategory(p.category ?? '');
    setDescription(p.description ?? '');
    setExistingImageUrl(p.image_url ?? null);
    setExistingLocalUri(p.local_image_uri ?? null);
    setPickedUri(null);
    setPickedBlob(null);
    setVariants(
      p.variants.length > 0
        ? p.variants.map((v) => ({ id: v.id, name: v.name, price: String(v.price) }))
        : [{ name: 'Regular', price: '' }],
    );
    setModalOpen(true);
  }, []);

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

      const product: Product = {
        id: productId,
        slug: editingProduct?.slug,
        name: name.trim(),
        category: category.trim() || null,
        description: description.trim() || null,
        cost_price: null,
        image_url: existingImageUrl,
        local_image_uri: pickedUri ?? existingLocalUri,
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
      const trimmedCat = category.trim();
      if (
        trimmedCat &&
        !customCategories.some((c) => c.trim().toLowerCase() === trimmedCat.toLowerCase())
      ) {
        await persistCategories([...customCategories, trimmedCat]);
      }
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

  const handleAddCategory = async () => {
    const t = newCatName.trim();
    if (!t) return;
    hapticLight();
    await persistCategories([...availableCategories, t]);
    setNewCatName('');
  };

  const handleRenameCategory = async (oldName: string, nextRaw: string) => {
    const nextName = nextRaw.trim();
    if (!nextName) return;
    hapticLight();

    const updatedList = availableCategories.map((c) =>
      c.toLowerCase() === oldName.toLowerCase() ? nextName : c,
    );
    await persistCategories(updatedList);

    const ts = nowIso();
    let touchedAny = false;
    for (const p of products) {
      if ((p.category ?? '').trim().toLowerCase() === oldName.toLowerCase()) {
        const updatedProduct: Product = {
          id: p.id,
          slug: p.slug,
          name: p.name,
          category: nextName,
          description: p.description ?? null,
          cost_price: p.cost_price ?? null,
          image_url: p.image_url ?? null,
          local_image_uri: p.local_image_uri ?? null,
          is_available: p.is_available,
          is_archived: p.is_archived,
          created_at: p.created_at,
          updated_at: ts,
          deleted_at: null,
          _pending: true,
        };
        await localDb.put('products', updatedProduct);
        await localDb.enqueueMutation({
          idempotency_key: generateUuid(),
          entity: 'products',
          action: 'update',
          record_id: p.id,
          updated_at: ts,
          data: updatedProduct,
        });
        touchedAny = true;
      }
    }

    if (activeCategory.toLowerCase() === oldName.toLowerCase()) {
      setActiveCategory(nextName);
    }
    if (category.trim().toLowerCase() === oldName.toLowerCase()) {
      setCategory(nextName);
    }
    setEditingCatOld(null);
    setEditingCatValue('');
    if (touchedAny) {
      notifyLocalChange();
    }
  };

  const handleDeleteCategory = async (catName: string) => {
    hapticLight();
    const next = availableCategories.filter((c) => c.toLowerCase() !== catName.toLowerCase());
    await persistCategories(next);
    if (activeCategory.toLowerCase() === catName.toLowerCase()) {
      setActiveCategory('All');
    }
    if (category.trim().toLowerCase() === catName.toLowerCase()) {
      setCategory('');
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

  const previewUri = pickedUri || existingLocalUri || existingImageUrl || null;

  const renderProductCard = useCallback(
    ({ item: p }: { item: ProductWithVariants }) => (
      <ProductRow
        product={p}
        onSelect={setDetailProduct}
        onEdit={openEdit}
        onDelete={setDeleteTarget}
      />
    ),
    [openEdit],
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
            {(['All', ...availableCategories] as const).map((cat) => (
              <Pressable
                key={cat}
                onPress={() => {
                  hapticLight();
                  setActiveCategory(cat);
                }}
                style={[styles.filterChip, activeCategory === cat && styles.filterChipActive]}
              >
                <Text style={[styles.filterText, activeCategory === cat && styles.filterTextActive]}>
                  {cat}
                </Text>
              </Pressable>
            ))}
            <Pressable
              onPress={() => {
                hapticLight();
                setEditingCatOld(null);
                setManageCatsOpen(true);
              }}
              style={[styles.filterChip, styles.manageCatChip]}
              accessibilityRole="button"
              accessibilityLabel="Manage categories"
            >
              <Ionicons name="add-circle-outline" size={14} color={theme.accent} />
              <Text style={[styles.filterText, { color: theme.accent }]}>Edit</Text>
            </Pressable>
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
                    {detailProduct.variants.map((v) => (
                      <Text key={v.id} style={styles.detailLine}>
                        {v.name}: <Text style={{ fontWeight: '700' }}>{formatMoney(v.price)}</Text>
                      </Text>
                    ))}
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
                <TextInput
                  value={category}
                  onChangeText={setCategory}
                  placeholder="Type new category or pick below"
                  placeholderTextColor={theme.muted}
                  style={styles.input}
                />
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
                  {availableCategories.map((cat) => (
                    <Pressable
                      key={cat}
                      onPress={() => {
                        hapticLight();
                        setCategory(category === cat ? '' : cat);
                      }}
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
                        setExistingImageUrl(null);
                        setExistingLocalUri(null);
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

        <Modal
          visible={manageCatsOpen}
          transparent
          animationType="fade"
          onRequestClose={() => {
            setEditingCatOld(null);
            setManageCatsOpen(false);
          }}
        >
          <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
            style={styles.modalBg}
          >
            <View style={[styles.modalCard, { margin: 18, maxHeight: '80%' }]}>
              <View style={styles.headerBetween}>
                <Text style={styles.modalTitle}>Manage Categories</Text>
                <AppButton
                  icon="close"
                  variant="icon"
                  onPress={() => {
                    setEditingCatOld(null);
                    setManageCatsOpen(false);
                  }}
                  accessibilityLabel="Close categories"
                />
              </View>

              <View style={styles.addCatRow}>
                <TextInput
                  value={newCatName}
                  onChangeText={setNewCatName}
                  placeholder="New category name..."
                  placeholderTextColor={theme.muted}
                  style={[styles.input, { flex: 1 }]}
                />
                <AppButton
                  label="Add"
                  compact
                  disabled={!newCatName.trim()}
                  onPress={handleAddCategory}
                />
              </View>

              <ScrollView contentContainerStyle={{ gap: 8, paddingVertical: 4 }}>
                {availableCategories.map((cat) => {
                  const isEditingThis = editingCatOld === cat;
                  return (
                    <View key={cat} style={styles.catManageRow}>
                      {isEditingThis ? (
                        <>
                          <TextInput
                            value={editingCatValue}
                            onChangeText={setEditingCatValue}
                            placeholder="Category name"
                            placeholderTextColor={theme.muted}
                            style={[styles.input, { flex: 1 }]}
                            autoFocus
                          />
                          <AppButton
                            icon="checkmark"
                            variant="icon"
                            iconColor={theme.success}
                            disabled={!editingCatValue.trim()}
                            onPress={() => handleRenameCategory(cat, editingCatValue)}
                            accessibilityLabel={`Save ${cat}`}
                          />
                          <AppButton
                            icon="close"
                            variant="icon"
                            onPress={() => {
                              setEditingCatOld(null);
                              setEditingCatValue('');
                            }}
                            accessibilityLabel="Cancel rename"
                          />
                        </>
                      ) : (
                        <>
                          <Text style={styles.catManageName}>{cat}</Text>
                          <AppButton
                            icon="create-outline"
                            variant="icon"
                            iconColor={theme.ink}
                            onPress={() => {
                              hapticLight();
                              setEditingCatOld(cat);
                              setEditingCatValue(cat);
                            }}
                            accessibilityLabel={`Rename ${cat}`}
                          />
                          <AppButton
                            icon="trash-outline"
                            variant="icon"
                            iconColor={theme.danger}
                            onPress={() => handleDeleteCategory(cat)}
                            accessibilityLabel={`Delete ${cat}`}
                          />
                        </>
                      )}
                    </View>
                  );
                })}
              </ScrollView>
            </View>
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
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 14, paddingVertical: 10, minHeight: 44 },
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
  manageCatChip: { flexDirection: 'row', alignItems: 'center', gap: 4, borderStyle: 'dashed' },
  addCatRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  catManageRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 12,
    paddingVertical: 8,
    borderRadius: 14,
    backgroundColor: 'rgba(247, 233, 178, 0.08)',
    borderWidth: 1,
    borderColor: 'rgba(247, 233, 178, 0.16)',
  },
  catManageName: { flex: 1, fontSize: 14, fontWeight: '600', color: theme.ink },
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
