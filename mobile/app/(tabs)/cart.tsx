import { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useFocusEffect, useRouter } from 'expo-router';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { mobileApiRequest, type CartLine, type CustomerCart } from '@/src/services/mobileApi';
import { ProductImage } from '@/src/components/ProductImage';
import { palette, radius, spacing, type AppColors } from '@/src/theme/tokens';

const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });

export default function CartScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user, loading } = useMobileAuth();
  const router = useRouter();

  return <SafeAreaView edges={['top', 'left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    {loading ? <View style={styles.gate}><ActivityIndicator accessibilityLabel="Đang kiểm tra đăng nhập" color={colors.brand} /></View>
      : user ? <CartContents key={user.id} colors={colors} />
        : <View style={styles.gate}>
          <View style={[styles.icon, { backgroundColor: colors.surfaceTint }]}><Ionicons name="bag-handle-outline" size={27} color={colors.brand} /></View>
          <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Giỏ hàng của bạn</Text>
          <Text style={[styles.body, styles.centerText, { color: colors.muted }]}>Đăng nhập để xem giỏ hàng được đồng bộ với tài khoản SkinSyntaxVN.</Text>
          <Pressable accessibilityRole="button" onPress={() => router.push('/sign-in')} style={({ pressed }) => [styles.primary, { backgroundColor: colors.brandStrong, opacity: pressed ? 0.8 : 1 }]}><Text style={[styles.primaryText, { color: '#FFFFFF' }]}>Đăng nhập</Text></Pressable>
          <Pressable accessibilityRole="button" onPress={() => router.push('/(tabs)/explore')} style={styles.textButton}><Text style={[styles.buttonText, { color: colors.brand }]}>Khám phá sản phẩm</Text></Pressable>
        </View>}
  </SafeAreaView>;
}

function CartContents({ colors }: { colors: AppColors }) {
  const router = useRouter();
  const [cart, setCart] = useState<CustomerCart | null>(null);
  const [selectedIds, setSelectedIds] = useState<string[] | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');
  const [busyProduct, setBusyProduct] = useState('');
  const requestId = useRef(0);
  const mutating = useRef(false);

  const acceptCart = useCallback((next: CustomerCart) => {
    if (!next || !Array.isArray(next.items)) throw new Error('Giỏ hàng trả về không đúng định dạng. Vui lòng thử lại.');
    setCart(next);
    setSelectedIds(previous => previous === null ? next.items.map(line => line.product_id) : previous.filter(id => next.items.some(line => line.product_id === id)));
  }, []);

  const loadCart = useCallback(async (refresh = false) => {
    if (mutating.current) return;
    const request = ++requestId.current;
    setLoading(true); setRefreshing(refresh); setError('');
    try {
      const response = await mobileApiRequest<{ cart: CustomerCart }>('cart.get');
      if (request === requestId.current) acceptCart(response.cart);
    } catch (cause) {
      if (request === requestId.current) setError(cause instanceof Error ? cause.message : 'Không tải được giỏ hàng.');
    } finally {
      if (request === requestId.current) { setLoading(false); setRefreshing(false); }
    }
  }, [acceptCart]);

  useFocusEffect(useCallback(() => {
    void loadCart();
    return () => { requestId.current++; };
  }, [loadCart]));

  const mutate = async (line: CartLine, quantity: number) => {
    if (mutating.current || loading) return;
    mutating.current = true;
    const request = ++requestId.current;
    setBusyProduct(line.product_id); setError('');
    try {
      const response = quantity <= 0
        ? await mobileApiRequest<{ cart: CustomerCart }>('cart.remove', { method: 'DELETE', body: { product_id: line.product_id } })
        : await mobileApiRequest<{ cart: CustomerCart }>('cart.set', { method: 'PUT', body: { product_id: line.product_id, quantity } });
      if (request === requestId.current) acceptCart(response.cart);
    } catch (cause) {
      // Keep the failure visible; a successful refresh must not erase it.
      if (request === requestId.current) setError(cause instanceof Error ? cause.message : 'Chưa thể cập nhật giỏ hàng. Tải lại để kiểm tra.');
    } finally {
      mutating.current = false;
      setBusyProduct('');
      if (request !== requestId.current) void loadCart();
    }
  };

  const selected = cart?.items.filter(line => selectedIds?.includes(line.product_id)) ?? [];
  const subtotal = selected.reduce((total, line) => total + line.line_total, 0);
  const quantity = selected.reduce((total, line) => total + line.quantity, 0);
  const allSelected = !!cart?.items.length && selected.length === cart.items.length;
  const locked = loading || !!busyProduct;
  const canPreview = selected.length > 0 && !locked && !error;

  return <>
    <FlatList data={cart?.items ?? []} keyExtractor={item => item.product_id} contentContainerStyle={styles.content}
      extraData={{ selectedIds, locked, busyProduct }}
      refreshControl={<RefreshControl refreshing={refreshing} enabled={!busyProduct} onRefresh={() => void loadCart(true)} tintColor={colors.brand} />}
      ListHeaderComponent={<View style={styles.header}>
        <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Giỏ hàng</Text>
        <Text style={[styles.body, { color: colors.muted }]}>Chọn sản phẩm bạn muốn xem trước khi đặt hàng.</Text>
        {loading && cart && <View style={styles.inline}><ActivityIndicator color={colors.brand} /><Text style={[styles.body, { color: colors.muted }]}>Đang cập nhật giá và tồn kho…</Text></View>}
        {!!error && <View accessibilityLiveRegion="polite" style={[styles.notice, { backgroundColor: colors.warningSurface }]}>
          <Text style={[styles.body, { color: colors.warning }]}>{error}</Text>
          {cart && <Text style={[styles.note, { color: colors.warning }]}>Dữ liệu bên dưới từ lần tải trước. Tải lại trước khi tiếp tục.</Text>}
          <Pressable accessibilityRole="button" disabled={locked} onPress={() => void loadCart(true)} style={styles.textButton}><Text style={[styles.buttonText, { color: colors.warning }]}>Tải lại giỏ hàng</Text></Pressable>
        </View>}
        {!!cart?.warnings.length && <Text accessibilityLiveRegion="polite" style={[styles.note, { color: colors.warning }]}>Một số sản phẩm không còn bán hoặc hết hàng đã được máy chủ loại khỏi giỏ.</Text>}
        {!!cart?.items.length && <Pressable accessibilityRole="checkbox" accessibilityLabel="Chọn tất cả sản phẩm" accessibilityState={{ checked: allSelected, disabled: locked }} disabled={locked}
          onPress={() => setSelectedIds(allSelected ? [] : cart.items.map(line => line.product_id))} style={styles.selectAll}>
          <Ionicons name={allSelected ? 'checkbox' : 'square-outline'} size={24} color={colors.brand} />
          <Text style={[styles.buttonText, { color: colors.text }]}>Chọn tất cả ({cart.items.length})</Text>
        </Pressable>}
      </View>}
      ListEmptyComponent={loading ? <View style={styles.status}><ActivityIndicator color={colors.brand} /><Text style={[styles.body, { color: colors.muted }]}>Đang tải giỏ hàng…</Text></View>
        : error ? null : <View style={[styles.empty, { backgroundColor: colors.surface, borderColor: colors.border }]}>
          <Ionicons name="bag-outline" size={34} color={colors.brand} />
          <Text style={[styles.emptyTitle, { color: colors.text }]}>Giỏ hàng đang trống</Text>
          <Text style={[styles.body, styles.centerText, { color: colors.muted }]}>Tìm sản phẩm phù hợp và thêm vào giỏ để xem lại tại đây.</Text>
          <Pressable accessibilityRole="button" onPress={() => router.push('/(tabs)/explore')} style={styles.textButton}><Text style={[styles.buttonText, { color: colors.brand }]}>Khám phá sản phẩm</Text></Pressable>
        </View>}
      renderItem={({ item }) => {
        const checked = !!selectedIds?.includes(item.product_id);
        return <View style={[styles.line, { backgroundColor: colors.surface, borderColor: checked ? colors.accent : colors.border }]}>
          <View style={styles.lineTop}>
            <Pressable accessibilityRole="checkbox" accessibilityLabel={`Chọn ${item.product.name}`} accessibilityState={{ checked, disabled: locked }} disabled={locked}
              onPress={() => setSelectedIds(previous => checked ? (previous ?? []).filter(id => id !== item.product_id) : [...(previous ?? []), item.product_id])} style={styles.check}>
              <Ionicons name={checked ? 'checkbox' : 'square-outline'} size={24} color={colors.brand} />
            </Pressable>
            <ProductImage uris={[item.product.image_url]} colors={colors} size="small" />
            <View style={styles.lineCopy}>
              {!!item.product.brand && <Text numberOfLines={1} style={[styles.brand, { color: colors.muted }]}>{item.product.brand}</Text>}
              <Text numberOfLines={3} style={[styles.productName, { color: colors.text }]}>{item.product.name}</Text>
              <Text style={[styles.price, { color: colors.brand }]}>{money.format(item.unit_price)}</Text>
            </View>
          </View>
          <View style={styles.controls}>
            <Pressable accessibilityRole="button" accessibilityLabel={`Xóa ${item.product.name}`} disabled={locked} onPress={() => void mutate(item, 0)} style={[styles.delete, { opacity: locked ? 0.5 : 1 }]}><Ionicons name="trash-outline" size={19} color={colors.warning} /></Pressable>
            <View style={styles.stepperGroup}>
              <Pressable accessibilityRole="button" accessibilityLabel={`Giảm ${item.product.name}`} accessibilityState={{ disabled: locked || item.quantity <= 1 }} disabled={locked || item.quantity <= 1} onPress={() => void mutate(item, item.quantity - 1)} style={[styles.stepper, { borderColor: colors.border, opacity: locked || item.quantity <= 1 ? 0.45 : 1 }]}><Ionicons name="remove" size={18} color={colors.brand} /></Pressable>
              {busyProduct === item.product_id ? <ActivityIndicator accessibilityLabel="Đang cập nhật số lượng" style={styles.quantity} color={colors.brand} /> : <Text accessibilityLabel={`Số lượng ${item.quantity}`} style={[styles.quantity, { color: colors.text }]}>{item.quantity}</Text>}
              <Pressable accessibilityRole="button" accessibilityLabel={`Tăng ${item.product.name}`} accessibilityState={{ disabled: locked || item.quantity >= item.stock }} disabled={locked || item.quantity >= item.stock} onPress={() => void mutate(item, item.quantity + 1)} style={[styles.stepper, { borderColor: colors.border, opacity: locked || item.quantity >= item.stock ? 0.45 : 1 }]}><Ionicons name="add" size={18} color={colors.brand} /></Pressable>
            </View>
          </View>
          <View style={styles.summaryRow}><Text style={[styles.note, { color: colors.muted }]}>{item.quantity >= item.stock ? 'Đã đạt số lượng còn lại' : 'Thành tiền'}</Text><Text style={[styles.price, { color: colors.text }]}>{money.format(item.line_total)}</Text></View>
        </View>;
      }}
      ListFooterComponent={cart?.items.length ? <Pressable accessibilityRole="button" onPress={() => router.push('/(tabs)/explore')} style={styles.textButton}><Text style={[styles.buttonText, { color: colors.brand }]}>Tiếp tục mua sắm</Text></Pressable> : null}
    />
    {!!cart?.items.length && <View style={[styles.checkoutBar, { backgroundColor: colors.surface, borderTopColor: colors.border }]}>
      <View style={styles.barContent}>
        <View style={styles.summaryRow}><Text style={[styles.body, { color: colors.muted }]}>Tạm tính · {quantity} sản phẩm đã chọn</Text><Text accessibilityLiveRegion="polite" style={[styles.total, { color: colors.text }]}>{money.format(subtotal)}</Text></View>
        <Text style={[styles.note, { color: colors.muted }]}>{selected.length ? 'Chưa bao gồm vận chuyển hoặc ưu đãi.' : 'Chọn ít nhất một sản phẩm để tiếp tục.'}</Text>
        <Pressable accessibilityRole="button" accessibilityState={{ disabled: !canPreview }} disabled={!canPreview}
          onPress={() => router.push({ pathname: '/checkout', params: { selected: JSON.stringify(selected.map(line => line.product_id)) } })}
          style={({ pressed }) => [styles.primary, { backgroundColor: canPreview ? colors.brandStrong : colors.surfaceTint, opacity: pressed ? 0.8 : 1 }]}>
          <Text style={[styles.primaryText, { color: canPreview ? '#FFFFFF' : colors.muted }]}>Xem trước thanh toán ({selected.length})</Text>
        </Pressable>
      </View>
    </View>}
  </>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, gap: spacing.md, paddingBottom: spacing.xl },
  header: { gap: spacing.sm }, title: { fontSize: 27, fontWeight: '800' }, body: { fontSize: 14, lineHeight: 21 }, centerText: { textAlign: 'center' },
  gate: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: spacing.xl, gap: spacing.md }, icon: { width: 54, height: 54, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  primary: { minHeight: 48, alignItems: 'center', justifyContent: 'center', borderRadius: radius.md, paddingHorizontal: spacing.lg, paddingVertical: spacing.md }, primaryText: { fontSize: 15, fontWeight: '800', textAlign: 'center' },
  status: { alignItems: 'center', gap: spacing.sm, paddingVertical: 32 }, empty: { alignItems: 'center', gap: spacing.sm, padding: spacing.xl, borderWidth: 1, borderRadius: radius.md, marginTop: spacing.md }, emptyTitle: { fontSize: 18, fontWeight: '800' },
  inline: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm }, notice: { padding: spacing.md, borderRadius: radius.md, gap: spacing.xs },
  line: { borderWidth: 1, borderRadius: radius.md, padding: spacing.md, gap: spacing.sm }, lineTop: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm }, lineCopy: { flex: 1, minWidth: 0, gap: spacing.xs }, brand: { fontSize: 12, fontWeight: '600' }, productName: { fontSize: 14, fontWeight: '700', lineHeight: 20 }, price: { fontSize: 14, fontWeight: '800' },
  selectAll: { minHeight: 44, flexDirection: 'row', alignItems: 'center', gap: spacing.sm }, check: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  controls: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }, stepperGroup: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs }, stepper: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderRadius: radius.sm }, quantity: { minWidth: 36, textAlign: 'center', fontWeight: '800', fontVariant: ['tabular-nums'] }, delete: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  checkoutBar: { borderTopWidth: 1 }, barContent: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, gap: spacing.sm }, summaryRow: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, justifyContent: 'space-between', alignItems: 'center' }, total: { fontSize: 21, fontWeight: '800', fontVariant: ['tabular-nums'] }, note: { fontSize: 12, lineHeight: 18 },
  textButton: { minHeight: 44, paddingHorizontal: spacing.sm, justifyContent: 'center', alignItems: 'center' }, buttonText: { fontSize: 14, fontWeight: '700' },
});
