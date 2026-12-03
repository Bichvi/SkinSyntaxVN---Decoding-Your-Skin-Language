import { useCallback, useState } from 'react';
import { FlatList, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useFocusEffect } from 'expo-router';

import { mobileApiRequest } from '@/src/services/mobileApi';
import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { AccountAccess, AccountState } from '@/src/components/AccountState';
import { ProductImage } from '@/src/components/ProductImage';
import { palette, radius, spacing } from '@/src/theme/tokens';

type OrderItem = { product_id: string; name: string; image_url: string; quantity: number; unit_price: number };
type Order = { id: string; placed_at: string | null; status: string; total: number; payment_method: string; items: OrderItem[] };
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });

export default function OrdersScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user } = useMobileAuth();
  const [orders, setOrders] = useState<Order[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');
  const load = useCallback(async (refresh = false) => {
    if (!user) return;
    if (refresh) setRefreshing(true);
    else setLoading(true);
    setError('');
    try { const response = await mobileApiRequest<{ orders: Order[] }>('account.orders'); setOrders(response.orders); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Không tải được đơn hàng.'); }
    finally { setLoading(false); setRefreshing(false); }
  }, [user]);
  useFocusEffect(useCallback(() => { void load(); }, [load]));

  return <SafeAreaView edges={['left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <AccountAccess colors={colors}>
    <FlatList data={orders} keyExtractor={item => item.id} contentContainerStyle={styles.content} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void load(true)} tintColor={colors.brand} />}
      ListHeaderComponent={<View style={styles.header}><Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Đơn hàng</Text><Text style={[styles.caption, { color: colors.muted }]}>Lịch sử đơn hàng từ tài khoản SkinSyntax.</Text>{!!error && <AccountState colors={colors} kind="error" title="Chưa tải được đơn hàng" message={error} actionLabel="Thử lại" onAction={() => void load()} busy={loading || refreshing} />}</View>}
      ListEmptyComponent={loading ? <AccountState colors={colors} kind="loading" title="Đang tải đơn hàng…" /> : !error ? <AccountState colors={colors} icon="receipt-outline" title="Chưa có đơn hàng" message="Đơn hàng đã đặt sẽ xuất hiện tại đây." /> : null}
      renderItem={({ item }) => <View style={[styles.order, { backgroundColor: colors.surface, borderColor: colors.border }]}>
        <View style={styles.orderHeader}><View style={{ flexGrow: 1, flexShrink: 1, minWidth: 120 }}><Text selectable style={[styles.orderId, { color: colors.text }]}>Đơn #{item.id}</Text><Text style={[styles.caption, { color: colors.muted }]}>{formatDate(item.placed_at)}</Text></View><Text style={[styles.status, { color: colors.secondary, backgroundColor: colors.surfaceTint }]}>{item.status || 'Đang xử lý'}</Text></View>
        {item.items.map((line, index) => <View key={`${line.product_id}-${index}`} style={styles.item}><ProductImage uris={[line.image_url]} colors={colors} size="small" /><View style={{ flex: 1, gap: 3 }}><Text numberOfLines={2} style={[styles.itemName, { color: colors.text }]}>{line.name || `Sản phẩm ${line.product_id}`}</Text><Text style={[styles.caption, { color: colors.muted }]}>{line.quantity} × {money.format(line.unit_price)}</Text></View></View>)}
        <View style={[styles.totalRow, { borderTopColor: colors.border }]}><Text style={[styles.caption, { color: colors.muted }]}>{item.payment_method || 'Tổng đơn hàng'}</Text><Text style={[styles.total, { color: colors.brand }]}>{money.format(item.total)}</Text></View>
      </View>}
    />
    </AccountAccess>
  </SafeAreaView>;
}

function formatDate(value: string | null): string {
  if (!value) return 'Ngày đặt chưa có thông tin';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('vi-VN', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

const styles = StyleSheet.create({ screen: { flex: 1 }, content: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, paddingBottom: 36, gap: spacing.md }, header: { marginBottom: 5, gap: spacing.sm }, title: { fontSize: 28, lineHeight: 36, fontWeight: '800', letterSpacing: -0.5 }, caption: { fontSize: 13, lineHeight: 20, marginTop: 3 }, order: { borderWidth: 1, borderRadius: radius.md, padding: spacing.lg, gap: spacing.md, marginBottom: spacing.sm }, orderHeader: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 }, orderId: { fontSize: 15, lineHeight: 22, fontWeight: '800' }, status: { maxWidth: '100%', fontSize: 12, lineHeight: 18, fontWeight: '700', overflow: 'hidden', paddingHorizontal: 10, paddingVertical: 6, borderRadius: radius.sm }, item: { flexDirection: 'row', alignItems: 'center', gap: 10 }, itemName: { fontSize: 14, fontWeight: '700', lineHeight: 21 }, totalRow: { borderTopWidth: StyleSheet.hairlineWidth, paddingTop: 12, flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center', justifyContent: 'space-between' }, total: { flexShrink: 1, fontSize: 16, lineHeight: 23, fontWeight: '800', fontVariant: ['tabular-nums'] },
});
