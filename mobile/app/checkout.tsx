import { useCallback, useRef, useState, type ReactNode } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { mobileApiRequest, type CustomerCart } from '@/src/services/mobileApi';
import { ProductImage } from '@/src/components/ProductImage';
import { palette, radius, spacing, type AppColors } from '@/src/theme/tokens';

type Profile = { ho_ten: string; email: string; so_dien_thoai: string };
type Address = { id: string; receiver_name: string; phone: string; province: string; ward: string; street: string; is_default: boolean };
type Voucher = { voucher_code: string; campaign_name: string; discount_type: string; discount_value: number; min_order_amount: number; status: string };
type Loyalty = { points: number; level: string };
type Remote<T> = { status: 'loading' } | { status: 'error'; message: string } | { status: 'ready'; value: T };
type Preview = { cart: Remote<CustomerCart>; profile: Remote<Profile>; addresses: Remote<Address[]>; vouchers: Remote<Voucher[]>; loyalty: Remote<Loyalty> };
const pending: Preview = { cart: { status: 'loading' }, profile: { status: 'loading' }, addresses: { status: 'loading' }, vouchers: { status: 'loading' }, loyalty: { status: 'loading' } };
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });
const levelNames: Record<string, string> = { Thuong: 'Thường', Bac: 'Bạc', Vang: 'Vàng', KimCuong: 'Kim cương' };
const voucherStatuses: Record<string, string> = { AVAILABLE: 'Chưa sử dụng', USED: 'Đã sử dụng', EXPIRED: 'Đã hết hạn', REVOKED: 'Đã thu hồi' };

function parseSelection(raw: string | string[] | undefined): string[] | null {
  if (typeof raw !== 'string') return null;
  try {
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) && parsed.every(id => typeof id === 'string' && id.length > 0) ? [...new Set<string>(parsed)] : null;
  } catch { return null; }
}

function resultState<T>(result: PromiseSettledResult<T>): Remote<T> {
  return result.status === 'fulfilled' ? { status: 'ready', value: result.value }
    : { status: 'error', message: result.reason instanceof Error ? result.reason.message : 'Không tải được dữ liệu. Vui lòng thử lại.' };
}

async function readField<T>(action: string, field: string, array = false): Promise<T> {
  const response = await mobileApiRequest<Record<string, T>>(action, { method: 'GET' });
  const value = response[field];
  if (value == null || (array && !Array.isArray(value)) || (!array && (typeof value !== 'object' || Array.isArray(value)))) {
    throw new Error('Máy chủ trả dữ liệu không đúng định dạng. Vui lòng thử lại.');
  }
  return value;
}

export default function CheckoutScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user, loading } = useMobileAuth();
  const router = useRouter();
  const params = useLocalSearchParams<{ selected?: string | string[] }>();

  return <SafeAreaView edges={['left', 'right', 'bottom']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <Stack.Screen options={{ title: 'Xem trước thanh toán', headerStyle: { backgroundColor: colors.surface }, headerTintColor: colors.text }} />
    {loading ? <View style={styles.gate}><ActivityIndicator accessibilityLabel="Đang kiểm tra đăng nhập" color={colors.brand} /></View>
      : user ? <CheckoutPreview key={user.id} colors={colors} selectedIds={parseSelection(params.selected)} />
        : <View style={styles.gate}>
          <Ionicons name="bag-handle-outline" size={34} color={colors.brand} />
          <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Đăng nhập để xem giỏ hàng</Text>
          <Text style={[styles.body, styles.centerText, { color: colors.muted }]}>Thông tin tài khoản và địa chỉ chỉ hiển thị sau khi đăng nhập.</Text>
          <Pressable accessibilityRole="button" onPress={() => router.push('/sign-in')} style={[styles.button, { backgroundColor: colors.brandStrong }]}><Text style={[styles.buttonText, { color: '#FFFFFF' }]}>Đăng nhập</Text></Pressable>
          <Pressable accessibilityRole="button" onPress={() => router.replace('/(tabs)/cart')} style={styles.textButton}><Text style={[styles.link, { color: colors.brand }]}>Về giỏ hàng</Text></Pressable>
          <Pressable accessibilityRole="button" onPress={() => router.replace('/(tabs)/explore')} style={styles.textButton}><Text style={[styles.link, { color: colors.brand }]}>Khám phá sản phẩm</Text></Pressable>
        </View>}
  </SafeAreaView>;
}

function CheckoutPreview({ colors, selectedIds }: { colors: AppColors; selectedIds: string[] | null }) {
  const router = useRouter();
  const [data, setData] = useState<Preview>(pending);
  const requestId = useRef(0);

  const load = useCallback(async () => {
    const request = ++requestId.current;
    setData(pending);
    // Each existing endpoint is read independently; no checkout/mutation contract is invented.
    const [cart, profile, addresses, vouchers, loyalty] = await Promise.allSettled([
      readField<CustomerCart>('cart.get', 'cart').then(value => {
        if (!Array.isArray(value.items)) throw new Error('Giỏ hàng trả về không đúng định dạng.');
        return value;
      }),
      readField<Profile>('account.profile', 'profile'),
      readField<Address[]>('account.addresses', 'addresses', true),
      readField<Voucher[]>('account.vouchers', 'vouchers', true),
      readField<Loyalty>('account.loyalty', 'loyalty'),
    ]);
    if (request === requestId.current) setData({ cart: resultState(cart), profile: resultState(profile), addresses: resultState(addresses), vouchers: resultState(vouchers), loyalty: resultState(loyalty) });
  }, []);

  useFocusEffect(useCallback(() => {
    void load();
    return () => { requestId.current++; };
  }, [load]));

  const cart = data.cart.status === 'ready' ? data.cart.value : null;
  const lines = cart?.items.filter(line => selectedIds?.includes(line.product_id)) ?? [];
  const subtotal = lines.reduce((sum, line) => sum + line.line_total, 0);
  const count = lines.reduce((sum, line) => sum + line.quantity, 0);
  const missingCount = (selectedIds?.length ?? 0) - lines.length;
  const loading = Object.values(data).some(value => value.status === 'loading');

  return <>
    <ScrollView contentContainerStyle={styles.content}>
      <View style={[styles.notice, { backgroundColor: colors.warningSurface }]}>
        <View style={styles.inline}><Ionicons name="information-circle-outline" size={22} color={colors.warning} /><Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.warning }]}>Chỉ xem trước · Chưa thể đặt hàng</Text></View>
        <Text style={[styles.body, { color: colors.warning }]}>Ứng dụng chưa có kết nối tạo đơn hàng. Màn hình này chỉ đọc thông tin để bạn kiểm tra; chưa áp dụng voucher, đổi điểm hoặc thanh toán.</Text>
      </View>

      <PreviewSection title="Sản phẩm đã chọn" state={data.cart} colors={colors} onRetry={() => void load()}>
        {!selectedIds?.length ? <Text style={[styles.body, { color: colors.muted }]}>Chưa có lựa chọn hợp lệ. Về giỏ hàng và chọn sản phẩm bạn muốn xem.</Text>
          : <>
            <Text style={[styles.note, { color: colors.muted }]}>Giá và số lượng được đọc lại từ giỏ hàng hiện tại, có thể khác lần xem trước.</Text>
            {missingCount > 0 && <Text accessibilityLiveRegion="polite" style={[styles.body, { color: colors.warning }]}>{missingCount} sản phẩm đã chọn không còn trong giỏ. Tạm tính chỉ bao gồm các dòng hiện có bên dưới.</Text>}
            {!!cart?.warnings.length && <Text style={[styles.note, { color: colors.warning }]}>Máy chủ đã loại một số sản phẩm không còn bán hoặc hết hàng khỏi giỏ.</Text>}
            {lines.map(line => <View key={line.product_id} style={[styles.product, { borderBottomColor: colors.border }]}>
              <ProductImage uris={[line.product.image_url]} colors={colors} size="small" />
              <View style={styles.productCopy}><Text style={[styles.link, { color: colors.text }]}>{line.product.name}</Text><Text style={[styles.note, { color: colors.muted }]}>{money.format(line.unit_price)} × {line.quantity}</Text><Text style={[styles.link, { color: colors.brand }]}>{money.format(line.line_total)}</Text></View>
            </View>)}
            {lines.length > 0 && <View style={styles.summaryRow}><Text style={[styles.body, { color: colors.muted }]}>Tạm tính ({count} sản phẩm)</Text><Text accessibilityLiveRegion="polite" style={[styles.total, { color: colors.text }]}>{money.format(subtotal)}</Text></View>}
          </>}
        <Pressable accessibilityRole="button" onPress={() => router.replace('/(tabs)/cart')} style={[styles.outlineButton, { borderColor: colors.border }]}><Text style={[styles.link, { color: colors.brand }]}>Về giỏ hàng để thay đổi</Text></Pressable>
      </PreviewSection>

      <PreviewSection title="Thông tin tài khoản" state={data.profile} colors={colors} onRetry={() => void load()}>
        {data.profile.status === 'ready' && <>
          <Text style={[styles.link, { color: colors.text }]}>{data.profile.value.ho_ten || 'Chưa có tên'}</Text>
          <Text style={[styles.body, { color: colors.muted }]}>{data.profile.value.email || 'Chưa có email'}</Text>
          <Text style={[styles.body, { color: colors.muted }]}>{data.profile.value.so_dien_thoai || 'Chưa có số điện thoại'}</Text>
        </>}
      </PreviewSection>

      <PreviewSection title="Địa chỉ đã lưu" state={data.addresses} colors={colors} onRetry={() => void load()}>
        {data.addresses.status === 'ready' && (data.addresses.value.length ? <>
          <Text style={[styles.note, { color: colors.muted }]}>Chỉ xem thông tin đã lưu; chưa xác nhận địa chỉ giao cho đơn hàng.</Text>
          {data.addresses.value.map(address => <View key={address.id} style={[styles.entry, { borderBottomColor: colors.border }]}>
            <Text style={[styles.link, { color: colors.text }]}>{address.receiver_name}{address.is_default ? ' · Mặc định' : ''}</Text>
            <Text style={[styles.body, { color: colors.muted }]}>{address.phone || 'Chưa có số điện thoại'}</Text>
            <Text style={[styles.body, { color: colors.text }]}>{[address.street, address.ward, address.province].filter(Boolean).join(', ') || 'Chưa có địa chỉ chi tiết'}</Text>
          </View>)}
        </> : <Text style={[styles.body, { color: colors.muted }]}>Tài khoản chưa lưu địa chỉ giao hàng.</Text>)}
      </PreviewSection>

      <PreviewSection title="Voucher trong tài khoản" state={data.vouchers} colors={colors} onRetry={() => void load()}>
        {data.vouchers.status === 'ready' && (data.vouchers.value.length ? <>
          <Text style={[styles.note, { color: colors.muted }]}>Thông tin từ ví voucher. Điều kiện áp dụng cho đơn hàng chưa được xác nhận.</Text>
          {data.vouchers.value.map((voucher, index) => <View key={`${voucher.voucher_code}-${index}`} style={[styles.entry, { borderBottomColor: colors.border }]}>
            <Text style={[styles.link, { color: colors.text }]}>{voucher.campaign_name || 'Voucher SkinSyntax'}</Text>
            <Text selectable style={[styles.link, { color: colors.brand }]}>{voucher.voucher_code}</Text>
            <Text style={[styles.body, { color: colors.muted }]}>{voucherStatuses[voucher.status] ?? voucher.status} · Đơn tối thiểu {money.format(voucher.min_order_amount)}</Text>
          </View>)}
        </> : <Text style={[styles.body, { color: colors.muted }]}>Tài khoản chưa có voucher.</Text>)}
      </PreviewSection>

      <PreviewSection title="Điểm thành viên" state={data.loyalty} colors={colors} onRetry={() => void load()}>
        {data.loyalty.status === 'ready' && <>
          <Text style={[styles.link, { color: colors.text }]}>{data.loyalty.value.points.toLocaleString('vi-VN')} điểm · Hạng {levelNames[data.loyalty.value.level] ?? data.loyalty.value.level}</Text>
          <Text style={[styles.note, { color: colors.muted }]}>Chỉ hiển thị số dư hiện tại. Chưa quy đổi điểm thành giảm giá.</Text>
        </>}
      </PreviewSection>

      <View style={[styles.section, { borderColor: colors.border }]}>
        <Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.text }]}>Các khoản chưa được xác nhận</Text>
        {['Phí vận chuyển', 'Ưu đãi áp dụng', 'Phương thức thanh toán', 'Tổng thanh toán'].map(label => <View key={label} style={styles.summaryRow}><Text style={[styles.body, { color: colors.muted }]}>{label}</Text><Text style={[styles.body, { color: colors.text }]}>Chưa xác định</Text></View>)}
      </View>
      <Pressable accessibilityRole="button" accessibilityState={{ disabled: loading }} disabled={loading} onPress={() => void load()} style={styles.textButton}><Text style={[styles.link, { color: loading ? colors.muted : colors.brand }]}>{loading ? 'Đang đọc dữ liệu…' : 'Tải lại thông tin xem trước'}</Text></Pressable>
    </ScrollView>
    <View style={[styles.footer, { borderTopColor: colors.border, backgroundColor: colors.surface }]}>
      <View style={styles.footerContent}>
        <Text style={[styles.note, { color: colors.muted }]}>Đặt hàng chưa khả dụng vì ứng dụng chưa có API tạo đơn. Chưa có đơn hàng nào được tạo từ màn hình này.</Text>
        <Pressable accessibilityRole="button" accessibilityState={{ disabled: true }} disabled style={[styles.button, { backgroundColor: colors.surfaceTint }]}><Ionicons name="lock-closed-outline" size={18} color={colors.muted} /><Text style={[styles.buttonText, { color: colors.muted }]}>Đặt hàng · Chưa khả dụng</Text></Pressable>
      </View>
    </View>
  </>;
}

function PreviewSection({ title, state, colors, onRetry, children }: { title: string; state: Remote<unknown>; colors: AppColors; onRetry: () => void; children: ReactNode }) {
  return <View style={[styles.section, { borderColor: colors.border }]}>
    <Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.text }]}>{title}</Text>
    {state.status === 'loading' ? <View style={styles.inline}><ActivityIndicator color={colors.brand} /><Text style={[styles.body, { color: colors.muted }]}>Đang tải…</Text></View>
      : state.status === 'error' ? <View accessibilityLiveRegion="polite" style={styles.stack}><Text style={[styles.body, { color: colors.warning }]}>{state.message}</Text><Pressable accessibilityRole="button" accessibilityLabel={`Thử tải lại ${title.toLowerCase()}`} onPress={onRetry} style={styles.textButton}><Text style={[styles.link, { color: colors.brand }]}>Thử lại</Text></Pressable></View>
        : children}
  </View>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, paddingBottom: spacing.xl, gap: spacing.xl }, gate: { flex: 1, padding: spacing.xl, alignItems: 'center', justifyContent: 'center', gap: spacing.md },
  title: { fontSize: 24, fontWeight: '800', textAlign: 'center' }, body: { fontSize: 14, lineHeight: 21 }, note: { fontSize: 12, lineHeight: 18 }, centerText: { textAlign: 'center' }, link: { fontSize: 14, lineHeight: 21, fontWeight: '700' }, sectionTitle: { fontSize: 17, fontWeight: '800', flexShrink: 1 },
  inline: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm }, stack: { gap: spacing.sm }, notice: { padding: spacing.lg, borderRadius: radius.md, gap: spacing.sm }, section: { borderBottomWidth: 1, paddingBottom: spacing.xl, gap: spacing.md },
  product: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, borderBottomWidth: 1, paddingVertical: spacing.md }, productCopy: { flex: 1, minWidth: 0, gap: spacing.xs }, entry: { borderBottomWidth: 1, paddingBottom: spacing.md, gap: spacing.xs }, summaryRow: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', gap: spacing.sm }, total: { fontSize: 21, fontWeight: '800', fontVariant: ['tabular-nums'] },
  textButton: { minHeight: 44, justifyContent: 'center', alignItems: 'center', paddingHorizontal: spacing.sm }, button: { minHeight: 48, borderRadius: radius.md, paddingHorizontal: spacing.lg, paddingVertical: spacing.md, alignItems: 'center', justifyContent: 'center', flexDirection: 'row', gap: spacing.sm }, buttonText: { fontSize: 14, fontWeight: '800', flexShrink: 1, textAlign: 'center' }, outlineButton: { minHeight: 48, padding: spacing.md, borderWidth: 1, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  footer: { borderTopWidth: 1 }, footerContent: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, gap: spacing.sm },
});
