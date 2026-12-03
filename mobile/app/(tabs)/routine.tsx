import { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { useFocusEffect, useRouter } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { mobileApiRequest, type MobileUser } from '@/src/services/mobileApi';
import { palette, radius, spacing, type AppColors } from '@/src/theme/tokens';

type SkinProfile = { loai_da?: string; van_de_da?: string[] | string; muc_do_nhay_cam?: string; muc_tieu_cham_soc?: string; ngan_sach?: number | null };
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });

export default function RoutineScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user, loading } = useMobileAuth();

  return <SafeAreaView edges={['top', 'left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    {loading ? <View style={styles.status}><ActivityIndicator accessibilityLabel="Đang kiểm tra đăng nhập" color={colors.brand} /></View>
      : <RoutineContents key={user?.id ?? 'guest'} user={user} colors={colors} />}
  </SafeAreaView>;
}

function RoutineContents({ user, colors }: { user: MobileUser | null; colors: AppColors }) {
  const router = useRouter();
  const [profile, setProfile] = useState<SkinProfile | null>(null);
  const [loading, setLoading] = useState(!!user);
  const [error, setError] = useState('');
  const [period, setPeriod] = useState<'am' | 'pm'>('am');
  const requestId = useRef(0);

  const loadSkinContext = useCallback(async () => {
    if (!user) return;
    const request = ++requestId.current;
    setLoading(true); setError(''); setProfile(null);
    try {
      const response = await mobileApiRequest<{ profiles: SkinProfile[] }>('account.skin-profile', { method: 'GET' });
      if (!Array.isArray(response.profiles)) throw new Error('Hồ sơ da trả về không đúng định dạng.');
      if (request === requestId.current) setProfile(response.profiles[0] ?? null);
    } catch (cause) {
      if (request === requestId.current) setError(cause instanceof Error ? cause.message : 'Không tải được hồ sơ da.');
    } finally {
      if (request === requestId.current) setLoading(false);
    }
  }, [user]);

  useFocusEffect(useCallback(() => {
    void loadSkinContext();
    return () => { requestId.current++; };
  }, [loadSkinContext]));

  const concerns = Array.isArray(profile?.van_de_da) ? profile.van_de_da.join(', ') : profile?.van_de_da ?? '';
  const skinContext = [
    profile?.loai_da ? `Loại da: ${profile.loai_da}` : '',
    concerns ? `Mối quan tâm: ${concerns}` : '',
    profile?.muc_do_nhay_cam ? `Độ nhạy cảm: ${profile.muc_do_nhay_cam}` : '',
    profile?.muc_tieu_cham_soc ? `Mục tiêu: ${profile.muc_tieu_cham_soc}` : '',
    profile?.ngan_sach != null ? `Ngân sách: ${money.format(profile.ngan_sach)}` : '',
  ].filter(Boolean).join('. ');
  const periodLabel = period === 'am' ? 'buổi sáng' : 'buổi tối';
  const prompt = `Gợi ý routine chăm sóc da ${periodLabel}. Dùng sản phẩm đang có trong catalog SkinSyntax, giải thích thứ tự, tần suất và lưu ý phối hợp hoạt chất.${skinContext ? ` Hồ sơ da của tôi: ${skinContext}.` : ' Tôi chưa cung cấp hồ sơ da; hãy hỏi thêm thông tin cần thiết trước khi cá nhân hóa.'} Chỉ tư vấn, không lưu routine, không thay đổi hồ sơ hoặc giỏ hàng.`;
  const createRoutine = () => {
    if (loading) return;
    // Assistant auto-sends its prompt param, so navigate only on an explicit send.
    router.push({ pathname: '/assistant', params: { prompt } });
  };

  return <ScrollView contentContainerStyle={styles.content}>
    <View style={styles.heading}>
      <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Routine chăm da</Text>
      <Text style={[styles.lead, { color: colors.muted }]}>Hiểu làn da, chọn buổi chăm sóc và cùng SYNA xây dựng gợi ý phù hợp.</Text>
    </View>

    <View style={[styles.profile, { backgroundColor: colors.surface, borderColor: colors.border }]}>
      <View style={styles.sectionRow}>
        <View style={styles.inline}><Ionicons name="person-circle-outline" size={25} color={colors.brand} /><Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.text }]}>Hồ sơ da của bạn</Text></View>
        <Pressable accessibilityRole="button" accessibilityLabel={user ? 'Xem và cập nhật hồ sơ da' : 'Đăng nhập để xem hồ sơ da'} onPress={() => router.push(user ? '/skin-profile' : '/sign-in')} style={styles.textButton}><Text style={[styles.link, { color: colors.brand }]}>{user ? 'Cập nhật' : 'Đăng nhập'}</Text></Pressable>
      </View>
      {!user ? <Text style={[styles.body, { color: colors.muted }]}>Bạn vẫn có thể hỏi SYNA khi chưa đăng nhập. Đăng nhập để dùng hồ sơ da đã lưu trong tài khoản.</Text>
        : loading ? <View style={styles.inline}><ActivityIndicator color={colors.brand} /><Text style={[styles.body, { color: colors.muted }]}>Đang tải hồ sơ da…</Text></View>
          : error ? <View accessibilityLiveRegion="polite" style={styles.stack}>
            <Text style={[styles.body, { color: colors.warning }]}>{error}</Text>
            <Text style={[styles.note, { color: colors.muted }]}>Chưa xác định được hồ sơ. Gợi ý bên dưới sẽ không kèm thông tin da.</Text>
            <Pressable accessibilityRole="button" onPress={() => void loadSkinContext()} style={styles.textButton}><Text style={[styles.link, { color: colors.brand }]}>Thử tải lại hồ sơ</Text></Pressable>
          </View>
            : !profile ? <View style={styles.stack}>
              <Text style={[styles.profileTitle, { color: colors.text }]}>Bạn chưa có hồ sơ da</Text>
              <Text style={[styles.body, { color: colors.muted }]}>Hoàn thành khảo sát để SYNA có thêm thông tin khi gợi ý.</Text>
              <Pressable accessibilityRole="button" onPress={() => router.push('/skin-profile')} style={[styles.outlineButton, { borderColor: colors.border }]}><Text style={[styles.link, { color: colors.brand }]}>Khảo sát da</Text><Ionicons name="arrow-forward" size={18} color={colors.brand} /></Pressable>
            </View>
              : <View style={styles.profileDetails}>
                {[
                  ['Loại da', profile.loai_da], ['Mối quan tâm', concerns],
                  ['Độ nhạy cảm', profile.muc_do_nhay_cam], ['Mục tiêu', profile.muc_tieu_cham_soc],
                  ['Ngân sách', profile.ngan_sach == null ? '' : money.format(profile.ngan_sach)],
                ].map(([label, value]) => <View key={label} style={styles.profileRow}><Text style={[styles.note, { color: colors.muted }]}>{label}</Text><Text style={[styles.profileValue, { color: colors.text }]}>{value || 'Chưa cập nhật'}</Text></View>)}
              </View>}
    </View>

    <View style={styles.heading}>
      <Text accessibilityRole="header" style={[styles.sectionTitle, { color: colors.text }]}>Bạn muốn chăm da lúc nào?</Text>
      <View accessibilityRole="tablist" style={[styles.switcher, { backgroundColor: colors.surfaceTint }]}>
        {(['am', 'pm'] as const).map(value => <Pressable key={value} accessibilityRole="tab" accessibilityState={{ selected: period === value }} onPress={() => setPeriod(value)}
          style={({ pressed }) => [styles.period, { backgroundColor: period === value ? colors.brandStrong : 'transparent', opacity: pressed ? 0.8 : 1 }]}>
          <Ionicons name={value === 'am' ? 'sunny-outline' : 'moon-outline'} size={20} color={period === value ? '#FFFFFF' : colors.muted} />
          <Text style={[styles.link, { color: period === value ? '#FFFFFF' : colors.muted }]}>{value === 'am' ? 'Buổi sáng · AM' : 'Buổi tối · PM'}</Text>
        </Pressable>)}
      </View>
    </View>

    <View style={[styles.feature, { backgroundColor: colors.surfaceTint }]}>
      <View style={styles.inline}><Ionicons name="sparkles-outline" size={24} color={colors.brand} /><Text accessibilityRole="header" style={[styles.featureTitle, { color: colors.text }]}>Cùng SYNA lên routine</Text></View>
      <Text style={[styles.body, { color: colors.muted }]}>Xem câu hỏi {periodLabel} trước khi gửi. Đổi AM/PM chỉ thay đổi câu hỏi trên màn hình.</Text>
      <Text accessibilityRole="header" style={[styles.link, { color: colors.text }]}>Nội dung sẽ gửi</Text>
      <Text selectable accessibilityLiveRegion="polite" style={[styles.body, { color: colors.text }]}>{prompt}</Text>
      <Pressable accessibilityRole="button" accessibilityState={{ disabled: loading }} disabled={loading} onPress={createRoutine} style={({ pressed }) => [styles.button, { backgroundColor: loading ? colors.border : colors.brandStrong, opacity: pressed ? 0.8 : 1 }]}>
        <Text style={[styles.buttonText, { color: loading ? colors.muted : '#FFFFFF' }]}>Soạn câu hỏi {periodLabel} với SYNA</Text><Ionicons name="arrow-forward" color={loading ? colors.muted : '#FFFFFF'} size={18} />
      </Pressable>
      <Text style={[styles.note, { color: colors.muted }]}>Câu hỏi sẽ được điền vào hội thoại để bạn xem lại và nhấn Gửi. Gợi ý chưa được lưu thành routine.</Text>
    </View>

    <Pressable accessibilityRole="button" onPress={() => router.push('/saved-routines')} style={({ pressed }) => [styles.destination, { borderColor: colors.border, opacity: pressed ? 0.78 : 1 }]}>
      <Ionicons name="bookmark-outline" size={22} color={colors.brand} />
      <View style={styles.destinationCopy}><Text style={[styles.profileTitle, { color: colors.text }]}>Routine đã lưu</Text><Text style={[styles.note, { color: colors.muted }]}>Chưa hỗ trợ lưu và đồng bộ routine.</Text></View>
      <Ionicons name="chevron-forward" size={19} color={colors.muted} />
    </Pressable>
    <Text style={[styles.note, { color: colors.muted }]}>Routine là gợi ý tham khảo. Khi mới dùng hoạt chất, hãy bắt đầu từ tần suất thấp và theo dõi phản ứng của da.</Text>
  </ScrollView>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { width: '100%', maxWidth: 760, alignSelf: 'center', padding: spacing.lg, paddingBottom: spacing.xxl, gap: spacing.xl }, heading: { gap: spacing.sm }, title: { fontSize: 27, fontWeight: '800' }, lead: { fontSize: 14, lineHeight: 21 },
  status: { flex: 1, justifyContent: 'center', alignItems: 'center' }, inline: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, flexShrink: 1 }, stack: { gap: spacing.sm }, body: { fontSize: 14, lineHeight: 22 }, note: { fontSize: 12, lineHeight: 18 },
  profile: { borderWidth: 1, borderRadius: radius.md, padding: spacing.lg, gap: spacing.md }, sectionRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: spacing.xs }, sectionTitle: { fontSize: 17, fontWeight: '800', flexShrink: 1 }, profileTitle: { fontSize: 15, fontWeight: '700' }, profileDetails: { gap: spacing.md }, profileRow: { gap: spacing.xs }, profileValue: { fontSize: 14, lineHeight: 20, fontWeight: '600' },
  textButton: { minHeight: 44, paddingHorizontal: spacing.sm, alignItems: 'center', justifyContent: 'center' }, link: { fontSize: 14, fontWeight: '700' }, outlineButton: { minHeight: 48, padding: spacing.md, borderWidth: 1, borderRadius: radius.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.sm },
  switcher: { flexDirection: 'row', flexWrap: 'wrap', padding: spacing.xs, borderRadius: radius.md, gap: spacing.xs }, period: { flex: 1, minWidth: 130, minHeight: 48, paddingHorizontal: spacing.sm, paddingVertical: spacing.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.sm, borderRadius: radius.sm },
  feature: { borderRadius: radius.md, padding: spacing.lg, gap: spacing.md }, featureTitle: { fontSize: 19, fontWeight: '800', flexShrink: 1 }, button: { minHeight: 48, borderRadius: radius.md, paddingHorizontal: spacing.lg, paddingVertical: spacing.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.sm }, buttonText: { fontSize: 14, fontWeight: '800', textAlign: 'center', flexShrink: 1 },
  destination: { minHeight: 76, flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.lg, borderTopWidth: 1, borderBottomWidth: 1 }, destinationCopy: { flex: 1, gap: spacing.xs },
});
