import { useCallback, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useFocusEffect } from 'expo-router';

import { mobileApiRequest } from '@/src/services/mobileApi';
import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { AccountAccess, AccountState } from '@/src/components/AccountState';
import { palette, radius, spacing } from '@/src/theme/tokens';

type Loyalty = { points: number; level: string };
const levelNames: Record<string, string> = { Thuong: 'Thường', Bac: 'Bạc', Vang: 'Vàng', KimCuong: 'Kim cương' };

export default function LoyaltyScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user } = useMobileAuth();
  const [loyalty, setLoyalty] = useState<Loyalty | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const load = useCallback(async () => {
    if (!user) return;
    setLoading(true); setError('');
    try { const response = await mobileApiRequest<{ loyalty: Loyalty }>('account.loyalty'); setLoyalty(response.loyalty); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Không tải được điểm thành viên.'); }
    finally { setLoading(false); }
  }, [user]);
  useFocusEffect(useCallback(() => { void load(); }, [load]));

  return <SafeAreaView edges={['left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <AccountAccess colors={colors}>
    <ScrollView contentContainerStyle={styles.content}>
      <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Điểm thành viên</Text>
      <Text style={[styles.caption, { color: colors.muted }]}>Điểm và hạng được đọc từ hồ sơ khách hàng trên SkinSyntax.</Text>
      {loading ? <AccountState colors={colors} kind="loading" title="Đang tải điểm thành viên…" /> : error ? <AccountState colors={colors} kind="error" title="Chưa tải được điểm thành viên" message={error} actionLabel="Thử lại" onAction={() => void load()} /> : loyalty ? <View style={[styles.card, { backgroundColor: colors.surfaceTint }]}>
        <View style={[styles.badge, { backgroundColor: colors.surface }]}><Ionicons name="ribbon-outline" size={27} color={colors.brand} /></View>
        <Text style={[styles.points, { color: colors.text }]}>{new Intl.NumberFormat('vi-VN').format(loyalty.points)}</Text>
        <Text style={[styles.pointsLabel, { color: colors.muted }]}>điểm tích lũy</Text>
        <View style={[styles.level, { backgroundColor: colors.surface }]}><Text style={[styles.levelLabel, { color: colors.brand }]}>{levelNames[loyalty.level] ?? loyalty.level}</Text></View>
      </View> : <AccountState colors={colors} icon="ribbon-outline" title="Chưa có thông tin thành viên" message="Điểm và hạng thành viên sẽ xuất hiện khi tài khoản có dữ liệu." />}
      {!error && <Pressable accessibilityRole="button" accessibilityState={{ disabled: loading, busy: loading }} disabled={loading} onPress={() => void load()} style={({ pressed }) => [styles.refresh, { borderColor: colors.border, backgroundColor: colors.surface, opacity: loading || pressed ? 0.6 : 1 }]}><Ionicons name="refresh-outline" size={18} color={colors.brand} /><Text style={[styles.refreshText, { color: colors.brand }]}>Cập nhật điểm</Text></Pressable>}
    </ScrollView>
    </AccountAccess>
  </SafeAreaView>;
}

const styles = StyleSheet.create({ screen: { flex: 1 }, content: { width: '100%', maxWidth: 620, alignSelf: 'center', padding: spacing.lg, paddingBottom: 36, gap: spacing.md }, title: { fontSize: 28, lineHeight: 36, fontWeight: '800', letterSpacing: -0.5 }, caption: { fontSize: 13, lineHeight: 20 }, card: { alignItems: 'center', borderRadius: radius.md, padding: spacing.xl, gap: 8, marginTop: spacing.sm }, badge: { width: 56, height: 56, alignItems: 'center', justifyContent: 'center', borderRadius: radius.pill, marginBottom: 8 }, points: { fontSize: 38, lineHeight: 48, fontWeight: '800', textAlign: 'center', fontVariant: ['tabular-nums'] }, pointsLabel: { fontSize: 14, lineHeight: 21 }, level: { borderRadius: radius.pill, paddingHorizontal: 15, paddingVertical: 8, marginTop: 8, maxWidth: '100%' }, levelLabel: { fontSize: 14, lineHeight: 21, fontWeight: '800', textAlign: 'center' }, refresh: { minHeight: 48, flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'center', gap: 8, padding: 12, borderWidth: 1, borderRadius: radius.md }, refreshText: { flexShrink: 1, fontSize: 14, lineHeight: 21, fontWeight: '700', textAlign: 'center' },
});
