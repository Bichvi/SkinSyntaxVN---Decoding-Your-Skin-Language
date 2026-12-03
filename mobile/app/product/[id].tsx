import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Modal, Pressable, ScrollView, StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { Stack, useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { ProductImage } from '@/src/components/ProductImage';
import { API_BASE_URL } from '@/src/config/api';
import { createIdempotencyKey, MobileApiError, mobileApiRequest } from '@/src/services/mobileApi';
import { palette, radius, spacing } from '@/src/theme/tokens';

type Product = {
  id: string; name: string; brand: string; category: string; price: number;
  image_url: string; available: boolean; stock: number | null;
  description: string; ingredients: unknown; usage: string; volume: string;
};
type Preview = { name?: string; image?: string; price?: string };
type CartOperation = { key: string; productId: string; quantity: number; userId: string };
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });

function imageUrls(value: unknown): string[] {
  if (Array.isArray(value)) return [...new Set(value.flatMap(imageUrls))];
  if (typeof value !== 'string' || !value.trim()) return [];
  if (value.trim().startsWith('[')) {
    try { return imageUrls(JSON.parse(value)); }
    catch { /* Fall through for a catalog value that is not a JSON list. */ }
  }
  return [...new Set(value.split(/[|;\r\n]+|,(?=\s*(?:https?:\/\/|\/))/).flatMap(candidate => {
    if (!candidate.trim()) return [];
    try {
      const base = new URL(API_BASE_URL.replace(/\/*$/, '/'));
      const url = new URL(candidate.trim(), base);
      if (url.username || url.password) return [];
      return url.protocol === 'https:' || (url.protocol === 'http:' && url.origin === base.origin) ? [url.href] : [];
    } catch { return []; }
  }))];
}

function readableText(value: unknown): string {
  if (Array.isArray(value)) return value.map(readableText).filter(Boolean).join(', ');
  if (value && typeof value === 'object') {
    const row = value as Record<string, unknown>;
    return readableText(row.ten_thanh_phan ?? row.inci_name ?? row.ingredient_name ?? row.name ?? row.ten ?? '');
  }
  if (typeof value !== 'string') return '';
  return value.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '')
    .replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, '')
    .replace(/<br\s*\/?\s*>|<\/(?:p|div|li|h[1-6])>/gi, '\n')
    .replace(/<[^>]*>/g, '')
    .replace(/&(?:nbsp|amp|lt|gt|quot|apos|#39);/g, entity => ({
      '&nbsp;': ' ', '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&apos;': "'", '&#39;': "'",
    })[entity] ?? entity).replace(/\n[ \t]+/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
}

export default function ProductDetailScreen() {
  const params = useLocalSearchParams<{ id: string; name?: string; image?: string; price?: string }>();
  const id = typeof params.id === 'string' ? params.id.trim() : '';
  return <ProductDetail key={id} id={id} preview={{
    name: typeof params.name === 'string' ? params.name : undefined,
    image: typeof params.image === 'string' ? params.image : undefined,
    price: typeof params.price === 'string' ? params.price : undefined,
  }} />;
}

function ProductDetail({ id, preview }: { id: string; preview: Preview }) {
  const router = useRouter();
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const onPrimary = palette.light.surface;
  const { user, loading: authLoading } = useMobileAuth();
  const userId = user?.id ?? '';
  const identity = useRef(userId);
  identity.current = userId;
  const mounted = useRef(true);
  const [product, setProduct] = useState<Product | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [reload, setReload] = useState(0);
  const [quantity, setQuantity] = useState(1);
  const [favorite, setFavorite] = useState<boolean | null>(null);
  const [favoriteLoading, setFavoriteLoading] = useState(false);
  const [favoriteBusy, setFavoriteBusy] = useState(false);
  const favoriteLock = useRef(false);
  const [favoriteError, setFavoriteError] = useState('');
  const favoriteVersion = useRef(0);
  const [adding, setAdding] = useState(false);
  const addLock = useRef(false);
  const operation = useRef<CartOperation | null>(null);
  const [cartError, setCartError] = useState('');
  const [cartSuccess, setCartSuccess] = useState('');
  const [retryingCart, setRetryingCart] = useState(false);
  const [imageIndex, setImageIndex] = useState(0);
  const [galleryOpen, setGalleryOpen] = useState(false);
  const gallery = useRef<ScrollView>(null);
  const { width } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const galleryWidth = Math.max(1, width - insets.left - insets.right);

  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);

  useEffect(() => {
    let active = true;
    setLoading(true); setLoadError(''); setProduct(null);
    if (!id || id.length > 80) {
      setLoadError('Mã sản phẩm không hợp lệ.'); setLoading(false);
      return;
    }
    void mobileApiRequest<{ product: Product }>('catalog.product', { params: { id } })
      .then(response => {
        if (!response.product?.id || !response.product.name) throw new Error('Không nhận được thông tin sản phẩm hợp lệ.');
        if (active) { setProduct(response.product); setImageIndex(0); }
      })
      .catch(cause => { if (active) setLoadError(cause instanceof Error ? cause.message : 'Không tải được sản phẩm.'); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [id, reload]);

  const productId = product?.id ?? id;
  const loadFavorites = useCallback(async () => {
    const version = ++favoriteVersion.current;
    const active = () => mounted.current && favoriteVersion.current === version;
    setFavorite(null); setFavoriteError('');
    if (!userId || !product) { setFavoriteLoading(false); return; }
    setFavoriteLoading(true);
    try {
      const response = await mobileApiRequest<{ product_ids: string[] }>('favorites.list');
      if (active()) setFavorite(response.product_ids.includes(productId));
    } catch (cause) {
      if (active()) setFavoriteError(cause instanceof Error ? cause.message : 'Không tải được yêu thích.');
    } finally { if (active()) setFavoriteLoading(false); }
  }, [product, productId, userId]);

  useFocusEffect(useCallback(() => {
    void loadFavorites();
    return () => { favoriteVersion.current += 1; };
  }, [loadFavorites]));

  useEffect(() => {
    operation.current = null;
    setRetryingCart(false); setCartError(''); setCartSuccess('');
  }, [userId]);

  useEffect(() => {
    if (galleryOpen) gallery.current?.scrollTo({ x: imageIndex * galleryWidth, animated: false });
  }, [galleryOpen, galleryWidth, imageIndex]);

  const urls = imageUrls(product ? product.image_url : preview.image);
  const name = product?.name ?? preview.name ?? 'Chi tiết sản phẩm';
  const stock = product?.stock;
  const maxQuantity = typeof stock === 'number' && Number.isFinite(stock) ? Math.min(300, Math.max(0, Math.floor(stock))) : 300;
  const purchasable = !!product?.available && maxQuantity > 0;
  const selectedQuantity = Math.max(1, Math.min(quantity, maxQuantity || 1));
  const quantityLocked = adding || retryingCart;
  const back = () => { if (router.canGoBack()) router.back(); else router.replace('/(tabs)/explore'); };

  const toggleFavorite = async () => {
    if (!product || authLoading || favoriteLock.current) return;
    if (!userId) { router.push('/sign-in'); return; }
    if (favorite === null) { void loadFavorites(); return; }
    favoriteLock.current = true; setFavoriteBusy(true); setFavoriteError('');
    const account = userId;
    try {
      const response = await mobileApiRequest<{ favorite: boolean }>('favorites.set', {
        method: 'PUT', body: { product_id: product.id, favorite: !favorite },
      });
      if (mounted.current && identity.current === account) setFavorite(response.favorite);
    } catch (cause) {
      if (mounted.current && identity.current === account) {
        setFavorite(null);
        setFavoriteError(cause instanceof Error ? cause.message : 'Chưa thể lưu yêu thích.');
      }
    } finally {
      favoriteLock.current = false;
      if (mounted.current) setFavoriteBusy(false);
    }
  };

  const addToCart = async () => {
    if (!product || !purchasable || addLock.current || authLoading) return;
    if (!userId) { router.push('/sign-in'); return; }
    addLock.current = true; setAdding(true); setCartError(''); setCartSuccess('');
    const current = operation.current ?? {
      key: createIdempotencyKey(), productId: product.id, quantity: selectedQuantity, userId,
    };
    operation.current = current;
    try {
      await mobileApiRequest('cart.add', {
        method: 'POST', body: { product_id: current.productId, quantity: current.quantity }, idempotencyKey: current.key,
      });
      if (!mounted.current || identity.current !== current.userId) return;
      operation.current = null;
      setRetryingCart(false);
      setCartSuccess(`Đã thêm ${current.quantity} sản phẩm vào giỏ hàng.`);
    } catch (cause) {
      if (!mounted.current || identity.current !== current.userId) return;
      // Keep the same key and quantity when a timeout or lost response may hide a successful write.
      const definitive = cause instanceof MobileApiError && [400, 401, 403, 404, 409, 422].includes(cause.status)
        && cause.code !== 'request_in_progress';
      if (definitive) operation.current = null;
      setRetryingCart(!definitive);
      setCartError(cause instanceof Error ? cause.message : 'Chưa thể thêm vào giỏ hàng. Vui lòng thử lại.');
    } finally {
      addLock.current = false;
      if (mounted.current) setAdding(false);
    }
  };

  const sections = product ? [
    { title: 'Về sản phẩm', text: readableText(product.description) },
    { title: 'Thành phần', text: readableText(product.ingredients) },
    { title: 'Hướng dẫn sử dụng', text: readableText(product.usage) },
  ] : [];

  return <SafeAreaView edges={['top', 'left', 'right', 'bottom']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <Stack.Screen options={{ headerShown: false }} />
    <View style={[styles.header, { borderColor: colors.border }]}>
      <Pressable accessibilityRole="button" accessibilityLabel="Quay lại" onPress={back} style={styles.iconButton}><Ionicons name="arrow-back" size={23} color={colors.text} /></Pressable>
      <Text numberOfLines={1} style={[styles.headerTitle, { color: colors.text }]}>Chi tiết sản phẩm</Text>
      <Pressable accessibilityRole="button" accessibilityLabel="Mở giỏ hàng" onPress={() => router.push('/(tabs)/cart')} style={styles.iconButton}><Ionicons name="bag-handle-outline" size={23} color={colors.brand} /></Pressable>
    </View>

    <ScrollView contentContainerStyle={styles.content}>
      {(product || (loading && (preview.name || urls.length > 0))) && <>
        <View style={[styles.hero, { backgroundColor: colors.surface }]}>
          <Pressable accessibilityRole="button" accessibilityLabel={`Xem ảnh toàn màn hình của ${name}`} disabled={!urls.length} onPress={() => setGalleryOpen(true)}>
            <ProductImage key={urls[imageIndex] ?? 'empty'} uris={urls[imageIndex] ? [urls[imageIndex]] : []} colors={colors} size="large" style={styles.heroImage} />
            {!!urls.length && <View style={[styles.expand, { backgroundColor: colors.surface }]}><Ionicons name="expand-outline" size={18} color={colors.brand} /><Text style={[styles.caption, { color: colors.text }]}>{imageIndex + 1} / {urls.length}</Text></View>}
          </Pressable>
          {urls.length > 1 && <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.thumbnails}>
            {urls.map((uri, index) => <Pressable key={uri} accessibilityRole="button" accessibilityLabel={`Xem ảnh ${index + 1}`} accessibilityState={{ selected: imageIndex === index }} onPress={() => setImageIndex(index)} style={[styles.thumbnail, { borderColor: imageIndex === index ? colors.brand : colors.border }]}>
              <ProductImage uris={[uri]} colors={colors} size="small" style={styles.thumbnailImage} />
            </Pressable>)}
          </ScrollView>}
        </View>
        <View style={styles.details}>
          <Text accessibilityRole="header" selectable style={[styles.name, { color: colors.text }]}>{name}</Text>
          {product ? <>
            {!!product.brand && <Text selectable style={[styles.body, { color: colors.muted }]}>{product.brand}</Text>}
            {!!product.category && <Text selectable style={[styles.caption, { color: colors.muted }]}>{product.category}</Text>}
            <Text style={[styles.price, { color: colors.brand }]}>{money.format(product.price)}</Text>
            <View style={styles.metadata}>
              <Text style={[styles.caption, { color: purchasable ? colors.secondary : colors.warning }]}>{purchasable ? 'Còn hàng' : 'Tạm hết hàng'}{purchasable && typeof stock === 'number' && Number.isFinite(stock) ? ` · ${stock} sản phẩm` : ''}</Text>
              {!!product.volume && <Text style={[styles.caption, { color: colors.text }]}>Dung tích: {product.volume}</Text>}
              <Text selectable style={[styles.caption, { color: colors.muted }]}>Mã sản phẩm: {product.id}</Text>
            </View>
            <Pressable accessibilityRole="button" accessibilityLabel={favoriteError ? 'Tải lại trạng thái yêu thích' : favorite ? 'Bỏ yêu thích' : 'Lưu yêu thích'} accessibilityState={{ selected: favorite === true, busy: favoriteBusy || favoriteLoading }} disabled={authLoading || favoriteBusy || favoriteLoading} onPress={() => void toggleFavorite()} style={[styles.favorite, { borderColor: colors.border, backgroundColor: colors.surface, opacity: favoriteBusy || favoriteLoading ? 0.6 : 1 }]}>
              {favoriteBusy || favoriteLoading ? <ActivityIndicator color={colors.brand} /> : <Ionicons name={favorite ? 'heart' : favoriteError ? 'refresh-outline' : 'heart-outline'} size={20} color={colors.brand} />}
              <Text style={[styles.buttonLabel, { color: colors.brand }]}>{favoriteLoading ? 'Đang tải yêu thích…' : favoriteBusy ? 'Đang lưu…' : favoriteError ? 'Thử tải lại yêu thích' : favorite ? 'Đã yêu thích' : 'Lưu yêu thích'}</Text>
            </Pressable>
            {!!favoriteError && <Text accessibilityLiveRegion="polite" style={[styles.caption, { color: colors.warning }]}>{favoriteError}</Text>}
          </> : !!preview.price && Number.isFinite(Number(preview.price)) && <Text style={[styles.body, { color: colors.muted }]}>Giá tham khảo: {money.format(Number(preview.price))}</Text>}
        </View>
      </>}

      {loading && <View style={styles.status}><ActivityIndicator color={colors.brand} /><Text style={[styles.body, { color: colors.muted }]}>Đang tải chi tiết sản phẩm…</Text></View>}
      {!!loadError && <View style={styles.status}>
        <Ionicons name="alert-circle-outline" size={32} color={colors.warning} />
        <Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.text }]}>Chưa thể mở sản phẩm</Text>
        <Text accessibilityLiveRegion="polite" style={[styles.statusText, { color: colors.muted }]}>{loadError}</Text>
        <Pressable accessibilityRole="button" onPress={() => setReload(current => current + 1)} style={[styles.favorite, { borderColor: colors.border }]}><Ionicons name="refresh-outline" size={19} color={colors.brand} /><Text style={[styles.buttonLabel, { color: colors.brand }]}>Thử lại</Text></Pressable>
      </View>}
      {sections.map(section => <View key={section.title} style={[styles.section, { borderColor: colors.border }]}>
        <Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.text }]}>{section.title}</Text>
        <Text selectable style={[styles.body, { color: section.text ? colors.text : colors.muted }]}>{section.text || 'Thông tin chưa được cập nhật.'}</Text>
      </View>)}
      {!!product && <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/assistant', params: { prompt: `Tư vấn cách dùng sản phẩm ${product.name} (mã ${product.id}) và lưu ý khi kết hợp với routine của tôi.` } })} style={[styles.askSyna, { backgroundColor: colors.surfaceTint }]}>
        <Ionicons name="chatbubble-ellipses-outline" size={23} color={colors.brand} /><View style={styles.flex}><Text style={[styles.buttonLabel, { color: colors.brand }]}>Hỏi SYNA về sản phẩm này</Text><Text style={[styles.caption, { color: colors.muted }]}>Soạn câu hỏi và gửi khi bạn sẵn sàng.</Text></View><Ionicons name="chevron-forward" size={19} color={colors.brand} />
      </Pressable>}
    </ScrollView>

    {!!product && <View style={[styles.purchaseBar, { backgroundColor: colors.surface, borderColor: colors.border }]}>
      <View style={styles.purchaseContent}>
        {!!cartError && <Text accessibilityLiveRegion="polite" style={[styles.caption, { color: colors.warning }]}>{cartError}{retryingCart ? ' Nhấn “Thử thêm lại” để kiểm tra cùng yêu cầu.' : ''}</Text>}
        {!!cartSuccess && <View style={styles.success}><Text accessibilityLiveRegion="polite" style={[styles.caption, styles.flex, { color: colors.secondary }]}>{cartSuccess}</Text><Pressable accessibilityRole="button" onPress={() => router.push('/(tabs)/cart')} style={styles.cartLink}><Text style={[styles.buttonLabel, { color: colors.brand }]}>Xem giỏ</Text></Pressable></View>}
        <View style={styles.purchaseRow}>
          <View style={[styles.quantity, { borderColor: colors.border }]}>
            <Pressable accessibilityRole="button" accessibilityLabel="Giảm số lượng" disabled={!purchasable || quantityLocked || selectedQuantity <= 1} onPress={() => { setQuantity(selectedQuantity - 1); setCartSuccess(''); }} style={[styles.iconButton, { opacity: !purchasable || quantityLocked || selectedQuantity <= 1 ? 0.4 : 1 }]}><Ionicons name="remove" size={20} color={colors.brand} /></Pressable>
            <Text accessibilityLabel={`Số lượng ${selectedQuantity}`} style={[styles.quantityValue, { color: colors.text }]}>{selectedQuantity}</Text>
            <Pressable accessibilityRole="button" accessibilityLabel="Tăng số lượng" disabled={!purchasable || quantityLocked || selectedQuantity >= maxQuantity} onPress={() => { setQuantity(selectedQuantity + 1); setCartSuccess(''); }} style={[styles.iconButton, { opacity: !purchasable || quantityLocked || selectedQuantity >= maxQuantity ? 0.4 : 1 }]}><Ionicons name="add" size={20} color={colors.brand} /></Pressable>
          </View>
          <View style={styles.total}><Text style={[styles.caption, { color: colors.muted }]}>Tạm tính</Text><Text style={[styles.buttonLabel, { color: colors.text }]}>{money.format(product.price * selectedQuantity)}</Text></View>
        </View>
        <Pressable accessibilityRole="button" accessibilityState={{ disabled: !purchasable || adding || authLoading, busy: adding }} disabled={!purchasable || adding || authLoading} onPress={() => void addToCart()} style={({ pressed }) => [styles.primary, { backgroundColor: colors.brandStrong, opacity: !purchasable || adding || authLoading || pressed ? 0.6 : 1 }]}>
          {adding ? <ActivityIndicator color={onPrimary} /> : <Ionicons name="bag-add-outline" size={21} color={onPrimary} />}
          <Text style={[styles.buttonLabel, { color: onPrimary }]}>{adding ? 'Đang thêm…' : !purchasable ? 'Tạm hết hàng' : retryingCart ? 'Thử thêm lại' : !userId ? 'Đăng nhập để thêm vào giỏ' : 'Thêm vào giỏ hàng'}</Text>
        </Pressable>
      </View>
    </View>}

    <Modal visible={galleryOpen} animationType="none" presentationStyle="fullScreen" onRequestClose={() => setGalleryOpen(false)} onShow={() => gallery.current?.scrollTo({ x: imageIndex * galleryWidth, animated: false })}>
      <SafeAreaView style={[styles.screen, { backgroundColor: colors.background }]}>
        <View style={styles.header}><Text numberOfLines={2} style={[styles.galleryTitle, { color: colors.text }]}>{name}</Text><Pressable accessibilityRole="button" accessibilityLabel="Đóng bộ ảnh" onPress={() => setGalleryOpen(false)} style={styles.iconButton}><Ionicons name="close" size={25} color={colors.text} /></Pressable></View>
        <ScrollView ref={gallery} horizontal pagingEnabled showsHorizontalScrollIndicator={false} style={styles.flex} onMomentumScrollEnd={event => setImageIndex(Math.max(0, Math.min(urls.length - 1, Math.round(event.nativeEvent.contentOffset.x / galleryWidth))))}>
          {urls.map((uri, index) => <View key={uri} accessible accessibilityLabel={`Ảnh ${index + 1} của ${name}`} style={{ width: galleryWidth, height: '100%' }}><ProductImage uris={[uri]} colors={colors} size="large" style={styles.fullImage} /></View>)}
        </ScrollView>
        <View style={styles.galleryControls}>
          <Pressable accessibilityRole="button" accessibilityLabel="Ảnh trước" disabled={imageIndex === 0} onPress={() => setImageIndex(current => current - 1)} style={[styles.iconButton, { opacity: imageIndex === 0 ? 0.35 : 1 }]}><Ionicons name="chevron-back" size={25} color={colors.brand} /></Pressable>
          <Text accessibilityLiveRegion="polite" style={[styles.body, { color: colors.text }]}>{imageIndex + 1} / {urls.length}</Text>
          <Pressable accessibilityRole="button" accessibilityLabel="Ảnh tiếp theo" disabled={imageIndex >= urls.length - 1} onPress={() => setImageIndex(current => current + 1)} style={[styles.iconButton, { opacity: imageIndex >= urls.length - 1 ? 0.35 : 1 }]}><Ionicons name="chevron-forward" size={25} color={colors.brand} /></Pressable>
        </View>
      </SafeAreaView>
    </Modal>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, flex: { flex: 1 },
  header: { minHeight: 60, paddingHorizontal: spacing.sm, flexDirection: 'row', alignItems: 'center', gap: spacing.sm, borderBottomWidth: StyleSheet.hairlineWidth },
  headerTitle: { flex: 1, fontSize: 16, fontWeight: '700', textAlign: 'center' }, iconButton: { width: 48, height: 48, alignItems: 'center', justifyContent: 'center' },
  content: { width: '100%', maxWidth: 760, alignSelf: 'center', paddingBottom: spacing.xl },
  hero: { paddingBottom: spacing.md }, heroImage: { height: 320, borderRadius: 0 }, expand: { position: 'absolute', bottom: spacing.md, right: spacing.lg, borderRadius: radius.pill, paddingHorizontal: 12, paddingVertical: 7, flexDirection: 'row', alignItems: 'center', gap: 7 },
  thumbnails: { paddingHorizontal: spacing.lg, paddingTop: spacing.md, gap: spacing.sm }, thumbnail: { padding: 3, borderWidth: 2, borderRadius: radius.sm }, thumbnailImage: { width: 56, height: 56, borderRadius: 4 },
  details: { padding: spacing.xl, gap: spacing.sm }, name: { fontSize: 25, lineHeight: 33, fontWeight: '800' }, body: { fontSize: 15, lineHeight: 23 }, caption: { fontSize: 13, lineHeight: 20 }, price: { fontSize: 25, lineHeight: 33, fontWeight: '800', marginTop: 6 }, metadata: { gap: 5, marginBottom: spacing.sm },
  favorite: { minHeight: 48, paddingHorizontal: spacing.lg, paddingVertical: spacing.sm, borderWidth: 1, borderRadius: radius.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.sm }, buttonLabel: { fontSize: 14, lineHeight: 21, fontWeight: '700', flexShrink: 1 },
  section: { padding: spacing.xl, borderTopWidth: StyleSheet.hairlineWidth, gap: spacing.md }, sectionTitle: { fontSize: 19, lineHeight: 26, fontWeight: '700' },
  status: { alignItems: 'center', padding: spacing.xxl, gap: spacing.md }, statusText: { textAlign: 'center', fontSize: 15, lineHeight: 23 },
  askSyna: { marginHorizontal: spacing.lg, padding: spacing.lg, minHeight: 76, borderRadius: radius.md, flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  purchaseBar: { borderTopWidth: StyleSheet.hairlineWidth }, purchaseContent: { width: '100%', maxWidth: 760, alignSelf: 'center', paddingHorizontal: spacing.lg, paddingVertical: spacing.md, gap: spacing.sm }, purchaseRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.md },
  quantity: { flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderRadius: radius.md }, quantityValue: { minWidth: 30, textAlign: 'center', fontSize: 16, fontWeight: '700' }, total: { flex: 1, alignItems: 'flex-end' },
  primary: { minHeight: 50, paddingHorizontal: spacing.md, paddingVertical: spacing.sm, borderRadius: radius.md, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: spacing.sm }, success: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm }, cartLink: { minHeight: 48, justifyContent: 'center', paddingHorizontal: spacing.sm },
  galleryTitle: { flex: 1, fontSize: 15, lineHeight: 21, fontWeight: '700', paddingLeft: spacing.sm }, fullImage: { width: '100%', height: '100%', borderRadius: 0 }, galleryControls: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: spacing.xl, padding: spacing.sm },
});
