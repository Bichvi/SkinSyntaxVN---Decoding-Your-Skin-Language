import { useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import Ionicons from '@expo/vector-icons/Ionicons';
import { openBrowserAsync } from 'expo-web-browser';
import { buildApiUrl, routes } from '@/src/config/api';
import { palette } from '@/src/theme/tokens';
export default function HelpScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light']; const [error, setError] = useState('');
  return <ScrollView style={{ backgroundColor: colors.background }} contentContainerStyle={{ padding: 24, width: '100%', maxWidth: 640, alignSelf: 'center', gap: 20 }}><Text accessibilityRole="header" style={{ color: colors.text, fontSize: 27, fontWeight: '800' }}>Mình có thể giúp gì?</Text><Text style={{ color: colors.muted, lineHeight: 23 }}>Thông tin hỗ trợ và chính sách chính thức của SkinSyntax. Các tài liệu dưới đây mở trong trình duyệt.</Text>{[{ title: 'Liên hệ hỗ trợ', route: routes.contact, icon: 'chatbubble-ellipses-outline' as const }, { title: 'Chính sách bảo mật', route: routes.privacy, icon: 'shield-checkmark-outline' as const }].map(item => <Pressable key={item.route} accessibilityRole="button" onPress={async () => { try { setError(''); await openBrowserAsync(buildApiUrl(item.route)); } catch { setError('Chưa mở được tài liệu. Vui lòng thử lại.'); } }} style={{ minHeight: 68, padding: 16, flexDirection: 'row', alignItems: 'center', gap: 14, backgroundColor: colors.surface, borderRadius: 14 }}><Ionicons name={item.icon} color={colors.brand} size={24} /><Text style={{ color: colors.text, fontSize: 16, fontWeight: '700', flex: 1 }}>{item.title}</Text><Ionicons name="open-outline" color={colors.muted} size={19} /></Pressable>)}{!!error && <View accessibilityLiveRegion="polite"><Text style={{ color: colors.warning }}>{error}</Text></View>}</ScrollView>;
}
