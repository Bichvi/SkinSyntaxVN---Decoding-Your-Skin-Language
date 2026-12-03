import Ionicons from '@expo/vector-icons/Ionicons';
import { useRouter } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { palette } from '@/src/theme/tokens';

export function FeatureAvailability({ title, description, icon }: { title: string; description: string; icon: React.ComponentProps<typeof Ionicons>['name'] }) {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const router = useRouter();
  return <ScrollView style={{ backgroundColor: colors.background }} contentContainerStyle={styles.content}><View style={[styles.icon, { backgroundColor: colors.surfaceTint }]}><Ionicons name={icon} size={32} color={colors.brand} /></View><Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>{title}</Text><Text style={[styles.body, { color: colors.muted }]}>{description}</Text><View style={[styles.notice, { backgroundColor: colors.warningSurface }]}><Ionicons name="information-circle-outline" size={22} color={colors.warning} /><Text style={[styles.body, { color: colors.warning, flex: 1 }]}>Chưa tích hợp trong ứng dụng. Nội dung sẽ xuất hiện khi dịch vụ được kết nối.</Text></View><Pressable accessibilityRole="button" style={[styles.button, { backgroundColor: colors.brandStrong }]} onPress={() => router.replace('/explore')}><Text style={styles.buttonText}>Khám phá sản phẩm</Text></Pressable><Pressable accessibilityRole="button" style={styles.button} onPress={() => router.canGoBack() ? router.back() : router.replace('/')}><Text style={{ color: colors.brand, fontWeight: '700' }}>Quay lại</Text></Pressable></ScrollView>;
}
const styles = StyleSheet.create({ content: { flexGrow: 1, width: '100%', maxWidth: 620, alignSelf: 'center', padding: 24, paddingTop: 48, gap: 18 }, icon: { width: 72, height: 72, borderRadius: 20, alignItems: 'center', justifyContent: 'center' }, title: { fontSize: 26, lineHeight: 34, fontWeight: '800' }, body: { fontSize: 15, lineHeight: 23 }, notice: { flexDirection: 'row', gap: 12, padding: 16, borderRadius: 14 }, button: { minHeight: 48, alignItems: 'center', justifyContent: 'center', borderRadius: 14, padding: 12 }, buttonText: { color: '#FFF', fontWeight: '700' } });
