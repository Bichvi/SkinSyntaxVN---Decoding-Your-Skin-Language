import { Pressable, ScrollView, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { setThemePreference } from '@/src/theme/preference';
import { palette } from '@/src/theme/tokens';
export default function SettingsScreen() {
  const dark = useColorScheme() === 'dark'; const colors = palette[dark ? 'dark' : 'light'];
  return <ScrollView style={{ backgroundColor: colors.background }} contentContainerStyle={{ padding: 24, width: '100%', maxWidth: 640, alignSelf: 'center', gap: 18 }}><Text accessibilityRole="header" style={{ color: colors.text, fontSize: 27, fontWeight: '800' }}>Theo cách của bạn</Text><Text style={{ color: colors.muted, fontSize: 14, lineHeight: 22 }}>Chọn giao diện phù hợp. Lựa chọn áp dụng trong phiên sử dụng này; app mở mới với giao diện sáng.</Text><View style={{ gap: 12 }}>{['Sáng', 'Tối'].map((name, index) => <Pressable key={name} accessibilityRole="radio" accessibilityState={{ checked: dark === (index === 1) }} onPress={() => setThemePreference(index ? 'dark' : 'light')} style={{ minHeight: 64, flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderRadius: 14, backgroundColor: colors.surface, borderWidth: 1, borderColor: dark === (index === 1) ? colors.brand : colors.border }}><Ionicons name={index ? 'moon-outline' : 'sunny-outline'} size={24} color={colors.brand} /><Text style={{ flex: 1, color: colors.text, fontSize: 16, fontWeight: '700' }}>{name}</Text>{dark === (index === 1) && <Ionicons name="checkmark-circle" color={colors.brand} size={23} />}</Pressable>)}</View><Text style={{ color: colors.muted, lineHeight: 22 }}>SkinSyntaxVN Mobile · 1.0.0</Text></ScrollView>;
}
