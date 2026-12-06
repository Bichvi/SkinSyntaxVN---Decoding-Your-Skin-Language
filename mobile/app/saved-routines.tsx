import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useRouter } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { palette, radius, spacing } from '@/src/theme/tokens';

export default function SavedRoutinesScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const { user, loading } = useMobileAuth();
  const router = useRouter();

  return <SafeAreaView edges={['left', 'right', 'bottom']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <Stack.Screen options={{ title: 'Routine đã lưu', headerStyle: { backgroundColor: colors.surface }, headerTintColor: colors.text }} />
    <ScrollView contentContainerStyle={styles.content}>
      <View style={[styles.icon, { backgroundColor: colors.surfaceTint }]}><Ionicons name="bookmark-outline" size={30} color={colors.brand} /></View>
      <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Lưu routine chưa khả dụng</Text>
      <Text style={[styles.body, { color: colors.muted }]}>Ứng dụng chưa hỗ trợ lưu và đồng bộ routine với tài khoản. Vì vậy, hiện chưa thể hiển thị danh sách routine đã lưu.</Text>
      <View style={[styles.notice, { backgroundColor: colors.surfaceTint }]}>
        <Text style={[styles.body, { color: colors.text }]}>Gợi ý trong hội thoại SYNA chưa được lưu thành routine. Tính năng này cũng chưa khả dụng sau khi đăng nhập.</Text>
      </View>
      <Pressable accessibilityRole="button" onPress={() => router.replace('/(tabs)/routine')} style={({ pressed }) => [styles.button, { backgroundColor: colors.brandStrong, opacity: pressed ? 0.8 : 1 }]}><Text style={[styles.buttonText, { color: colors.background }]}>Về Routine để hỏi SYNA</Text></Pressable>
      {!loading && !user && <Pressable accessibilityRole="button" onPress={() => router.push('/sign-in')} style={styles.textButton}><Text style={[styles.buttonText, { color: colors.brand }]}>Đăng nhập để quản lý hồ sơ da</Text></Pressable>}
      <Pressable accessibilityRole="button" onPress={() => router.replace('/(tabs)/explore')} style={styles.textButton}><Text style={[styles.buttonText, { color: colors.brand }]}>Khám phá sản phẩm</Text></Pressable>
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { flexGrow: 1, width: '100%', maxWidth: 600, alignSelf: 'center', justifyContent: 'center', padding: spacing.xl, gap: spacing.lg },
  icon: { width: 60, height: 60, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' }, title: { fontSize: 25, fontWeight: '800' }, body: { fontSize: 14, lineHeight: 22 }, notice: { padding: spacing.lg, borderRadius: radius.md },
  button: { minHeight: 48, paddingHorizontal: spacing.lg, paddingVertical: spacing.md, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' }, buttonText: { fontSize: 14, fontWeight: '700', textAlign: 'center' }, textButton: { minHeight: 44, paddingHorizontal: spacing.sm, paddingVertical: spacing.sm, justifyContent: 'center', alignItems: 'center' },
});
