import { useCallback, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { useFocusEffect, useRouter } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';
import { SafeAreaView } from 'react-native-safe-area-context';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { mobileApiRequest } from '@/src/services/mobileApi';
import { ProductImage } from '@/src/components/ProductImage';
import { AccountAccess, AccountState } from '@/src/components/AccountState';
import { palette, radius, spacing } from '@/src/theme/tokens';

type Product = { id: string; name: string; brand: string; category: string; price: number; image_url: string; available: boolean };
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });

export default function FavoritesScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user } = useMobileAuth();
  const router = useRouter();
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');
  const [loadError, setLoadError] = useState('');
  const [removingId, setRemovingId] = useState('');

  const load = useCallback(async (refresh = false) => {
    if (!user) return;
    if (refresh) setRefreshing(true);
    else setLoading(true);
    setLoadError('');
    try {
      const response = await mobileApiRequest<{ items: Product[] }>('favorites.list');
      setProducts(response.items);
    } catch (cause) { setLoadError(cause instanceof Error ? cause.message : 'Không tải được yêu thích.'); }
    finally { setLoading(false); setRefreshing(false); }
  }, [user]);
  useFocusEffect(useCallback(() => { void load(); }, [load]));

  const remove = async (product: Product) => {
    if (removingId || !user) return;
    setRemovingId(product.id); setError('');
    try {
      await mobileApiRequest('favorites.set', { method: 'PUT', body: { product_id: product.id, favorite: false } });
      setProducts(current => current.filter(item => item.id !== product.id));
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Chưa thể cập nhật yêu thích.'); }
    finally { setRemovingId(''); }
  };

  return <SafeAreaView edges={['left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <AccountAccess colors={colors}>
    <FlatList data={products} keyExtractor={item => item.id} contentContainerStyle={styles.content} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void load(true)} tintColor={colors.brand} />}
      ListHeaderComponent={<View style={styles.header}><Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Sản phẩm yêu thích</Text><Text style={[styles.body, { color: colors.muted }]}>Những lựa chọn bạn muốn xem lại.</Text>{!!loadError && <AccountState colors={colors} kind="error" title="Chưa tải được yêu thích" message={loadError} actionLabel="Thử lại" onAction={() => void load()} busy={loading || refreshing} />}{!!error && <Text accessibilityLiveRegion="polite" style={[styles.body, { color: colors.warning }]}>{error} Bạn có thể chạm lại nút yêu thích để thử lại.</Text>}</View>}
      ListEmptyComponent={loading ? <AccountState colors={colors} kind="loading" title="Đang tải yêu thích…" /> : !loadError ? <AccountState colors={colors} icon="heart-outline" title="Chưa có sản phẩm yêu thích" message="Lưu sản phẩm bạn quan tâm để dễ dàng tìm lại tại đây." /> : null}
      renderItem={({ item }) => <View style={[styles.row, { backgroundColor: colors.surface, borderColor: colors.border }]}>
        <Pressable accessibilityRole="button" accessibilityLabel={`Xem ${item.name}`} onPress={() => router.push({ pathname: '/product/[id]', params: { id: item.id } } as never)} style={({ pressed }) => [styles.product, { opacity: pressed ? 0.7 : 1 }]}>
          <ProductImage uris={[item.image_url]} colors={colors} size="small" />
          <View style={styles.copy}><Text style={[styles.brand, { color: colors.muted }]}>{item.brand}</Text><Text style={[styles.name, { color: colors.text }]}>{item.name}</Text><Text style={[styles.price, { color: colors.brand }]}>{money.format(item.price)}</Text>{!item.available && <Text style={[styles.body, { color: colors.muted }]}>Tạm hết hàng</Text>}</View>
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel={`Bỏ yêu thích ${item.name}`} accessibilityState={{ disabled: !!removingId, busy: removingId === item.id }} disabled={!!removingId} onPress={() => void remove(item)} style={({ pressed }) => [styles.remove, { backgroundColor: colors.surfaceTint, opacity: pressed || (removingId && removingId !== item.id) ? 0.6 : 1 }]}>{removingId === item.id ? <ActivityIndicator color={colors.brand} /> : <Ionicons name="heart" size={21} color={colors.brand} />}</Pressable>
      </View>}
    />
    </AccountAccess>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, paddingBottom: 36 }, header: { gap: spacing.sm, marginBottom: spacing.lg }, title: { fontSize: 28, lineHeight: 36, fontWeight: '800', letterSpacing: -0.5 }, body: { fontSize: 13, lineHeight: 20 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderRadius: radius.md, padding: spacing.md, marginBottom: spacing.sm }, product: { flex: 1, minHeight: 64, flexDirection: 'row', alignItems: 'center', gap: 10 }, copy: { flex: 1, minWidth: 0, gap: 4 }, brand: { fontSize: 12, lineHeight: 18, fontWeight: '700' }, name: { fontSize: 14, lineHeight: 21, fontWeight: '700' }, price: { fontSize: 14, lineHeight: 21, fontWeight: '800', fontVariant: ['tabular-nums'] }, remove: { width: 44, height: 44, borderRadius: radius.pill, alignItems: 'center', justifyContent: 'center' },
});
