import { useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { AccountAccess, AccountState } from '@/src/components/AccountState';
import { palette, radius, spacing } from '@/src/theme/tokens';

const links = [
  { route: '/profile', icon: 'person-outline' as const, title: 'Hồ sơ cá nhân', detail: 'Thông tin tài khoản SkinSyntax.' },
  { route: '/addresses', icon: 'location-outline' as const, title: 'Địa chỉ giao hàng', detail: 'Địa chỉ được lưu theo tài khoản.' },
  { route: '/skin-profile', icon: 'water-outline' as const, title: 'Hồ sơ da', detail: 'Loại da, vấn đề da và ngân sách.' },
  { route: '/orders', icon: 'receipt-outline' as const, title: 'Đơn hàng', detail: 'Lịch sử đơn hàng của bạn.' },
  { route: '/favorites', icon: 'heart-outline' as const, title: 'Sản phẩm yêu thích', detail: 'Các sản phẩm bạn đã lưu.' },
  { route: '/vouchers', icon: 'ticket-outline' as const, title: 'Ví voucher', detail: 'Ưu đãi đã nhận theo tài khoản.' },
  { route: '/loyalty', icon: 'ribbon-outline' as const, title: 'Điểm thành viên', detail: 'Hạng thành viên và điểm hiện có.' },
  { route: '/notifications', icon: 'notifications-outline' as const, title: 'Thông báo', detail: 'Cập nhật dành cho tài khoản của bạn.' },
  { route: '/livestream', icon: 'videocam-outline' as const, title: 'Livestream', detail: 'Khám phá các phiên phát trực tiếp.' },
];

export default function AccountScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const router = useRouter();
  const { user, loading, error, signOut, refresh } = useMobileAuth();
  const [actionError, setActionError] = useState('');
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const retry = async () => {
    if (refreshing) return;
    setRefreshing(true); setActionError('');
    try { await refresh(); }
    catch (cause) { setActionError(cause instanceof Error ? cause.message : 'Không thể cập nhật tài khoản.'); }
    finally { setRefreshing(false); }
  };

  const logout = async () => {
    setBusy(true); setActionError('');
    try { await signOut(); }
    catch (cause) { setActionError(cause instanceof Error ? cause.message : 'Chưa thể đăng xuất.'); }
    finally { setBusy(false); }
  };

  return <SafeAreaView edges={['top', 'left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <AccountAccess colors={colors}>
    <ScrollView contentContainerStyle={styles.content}>
      <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Tài khoản</Text>
      <Text style={[styles.body, { color: colors.muted }]}>Quản lý thông tin, đơn hàng và các mục đã lưu.</Text>
      {loading ? <View style={styles.center}><ActivityIndicator color={colors.brand} /><Text style={{ color: colors.muted, marginTop: 10 }}>Đang kiểm tra phiên đăng nhập…</Text></View> : user ? <>
        <View style={[styles.identity, { backgroundColor: colors.surfaceTint }]}>
          <View style={[styles.avatar, { backgroundColor: colors.surface }]}><Ionicons name="person-outline" size={25} color={colors.brand} /></View>
          <View style={{ flex: 1, minWidth: 0, gap: 3 }}>
            <Text style={[styles.name, { color: colors.text }]}>{user.ho_ten || 'Khách hàng SkinSyntax'}</Text>
            <Text style={[styles.body, { color: colors.muted }]}>{user.email}</Text>
            <Text style={[styles.sync, { color: colors.secondary }]}>Đã đăng nhập</Text>
          </View>
        </View>
        {!!(error || actionError) && <AccountState colors={colors} kind="error" title="Chưa thể cập nhật tài khoản" message={actionError || error} actionLabel="Thử lại" onAction={() => void retry()} busy={refreshing} />}
        <View style={[styles.linkGroup, { backgroundColor: colors.surface, borderColor: colors.border }]}>
        {links.map((link, index) => <Pressable key={link.route} accessibilityRole="button" onPress={() => router.push(link.route as never)}
          style={({ pressed }) => [styles.link, { backgroundColor: pressed ? colors.surfaceTint : colors.surface, borderColor: colors.border, borderBottomWidth: index === links.length - 1 ? 0 : StyleSheet.hairlineWidth }]}>
          <View style={[styles.linkIcon, { backgroundColor: colors.surfaceTint }]}><Ionicons name={link.icon} size={21} color={colors.brand} /></View>
          <View style={{ flex: 1, minWidth: 0, gap: 3 }}><Text style={[styles.linkTitle, { color: colors.text }]}>{link.title}</Text><Text style={[styles.body, { color: colors.muted }]}>{link.detail}</Text></View>
          <Ionicons name="chevron-forward" size={18} color={colors.muted} />
        </Pressable>)}
        </View>
        <Pressable accessibilityRole="button" accessibilityState={{ disabled: busy, busy }} disabled={busy} onPress={logout} style={({ pressed }) => [styles.logout, { borderColor: colors.border, opacity: pressed || busy ? 0.6 : 1 }]}>
          {busy ? <ActivityIndicator color={colors.brand} /> : <Ionicons name="log-out-outline" size={18} color={colors.brand} />}
          <Text style={[styles.logoutText, { color: colors.brand }]}>Đăng xuất</Text>
        </Pressable>
      </> : null}
    </ScrollView>
    </AccountAccess>
    {!!actionError && !user && <Text accessibilityLiveRegion="polite" style={[styles.error, { color: colors.warning }]}>{actionError}</Text>}
    <View style={[styles.utilities, { borderTopColor: colors.border }]}>
      <Pressable accessibilityRole="button" onPress={() => router.push('/settings' as never)} style={({ pressed }) => [styles.utility, { backgroundColor: pressed ? colors.surfaceTint : colors.surface, borderColor: colors.border }]}><Ionicons name="settings-outline" size={20} color={colors.brand} /><Text style={[styles.utilityText, { color: colors.text }]}>Cài đặt</Text></Pressable>
      <Pressable accessibilityRole="button" onPress={() => router.push('/help' as never)} style={({ pressed }) => [styles.utility, { backgroundColor: pressed ? colors.surfaceTint : colors.surface, borderColor: colors.border }]}><Ionicons name="help-circle-outline" size={20} color={colors.brand} /><Text style={[styles.utilityText, { color: colors.text }]}>Trợ giúp</Text></Pressable>
    </View>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, gap: spacing.md, paddingBottom: 36 },
  title: { fontSize: 28, lineHeight: 36, fontWeight: '800', letterSpacing: -0.5 }, center: { alignItems: 'center', paddingVertical: 50 },
  identity: { flexDirection: 'row', alignItems: 'center', gap: 13, borderRadius: radius.lg, padding: spacing.lg, marginBottom: 3 },
  avatar: { width: 50, height: 50, alignItems: 'center', justifyContent: 'center', borderRadius: radius.pill },
  name: { fontSize: 17, fontWeight: '800' }, body: { fontSize: 13, lineHeight: 19 }, sync: { fontSize: 12, lineHeight: 17, fontWeight: '700', marginTop: 2 },
  linkGroup: { borderWidth: 1, borderRadius: radius.md, overflow: 'hidden', marginVertical: spacing.sm },
  link: { minHeight: 80, flexDirection: 'row', alignItems: 'center', gap: 12, padding: spacing.md },
  linkIcon: { width: 42, height: 42, alignItems: 'center', justifyContent: 'center', borderRadius: radius.md }, linkTitle: { fontSize: 15, fontWeight: '800' },
  logout: { minHeight: 48, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 9, borderWidth: 1, borderRadius: radius.md, marginTop: 3 }, logoutText: { fontSize: 14, fontWeight: '800' },
  error: { fontSize: 13, lineHeight: 19, textAlign: 'center', paddingHorizontal: spacing.lg },
  utilities: { width: '100%', maxWidth: 760, alignSelf: 'center', flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, padding: spacing.lg, borderTopWidth: StyleSheet.hairlineWidth },
  utility: { flexGrow: 1, flexBasis: 130, minHeight: 48, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.sm, borderWidth: 1, borderRadius: radius.md, padding: spacing.md },
  utilityText: { flexShrink: 1, fontSize: 14, lineHeight: 20, fontWeight: '700' },
});
