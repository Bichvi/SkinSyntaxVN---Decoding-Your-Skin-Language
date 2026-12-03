import { useRef, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { WebsiteDestination } from '@/src/components/WebsiteDestination';
import { routes } from '@/src/config/api';
import { palette, radius, spacing } from '@/src/theme/tokens';

export default function SignInScreen() {
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const router = useRouter();
  const { signIn } = useMobileAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const passwordInput = useRef<TextInput>(null);
  const disabled = busy || !email.trim() || !password;

  const submit = async () => {
    if (disabled) return;
    setBusy(true); setError('');
    try {
      await signIn(email, password);
      router.replace('/(tabs)/account');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Không thể đăng nhập lúc này.');
    } finally { setBusy(false); }
  };

  return <SafeAreaView edges={['left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={styles.content}>
        <View style={[styles.mark, { backgroundColor: colors.surfaceTint }]}><Ionicons name="person-circle-outline" size={30} color={colors.brand} /></View>
        <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Đăng nhập SkinSyntax</Text>
        <Text style={[styles.description, { color: colors.muted }]}>Dùng cùng tài khoản với website để tải giỏ hàng, hồ sơ và dữ liệu đã lưu.</Text>
        <View style={styles.field}>
          <Text style={[styles.label, { color: colors.text }]}>Email</Text>
          <TextInput accessibilityLabel="Email" autoComplete="email" textContentType="emailAddress" keyboardType="email-address" autoCapitalize="none" autoCorrect={false} editable={!busy} value={email} onChangeText={setEmail} returnKeyType="next" onSubmitEditing={() => passwordInput.current?.focus()} submitBehavior="submit" placeholder="ten@email.com" placeholderTextColor={colors.muted} style={[styles.input, { color: colors.text, backgroundColor: colors.surface, borderColor: colors.border }]} />
        </View>
        <View style={styles.field}>
          <Text style={[styles.label, { color: colors.text }]}>Mật khẩu</Text>
          <View style={[styles.passwordRow, { backgroundColor: colors.surface, borderColor: colors.border }]}>
            <TextInput ref={passwordInput} accessibilityLabel="Mật khẩu" autoComplete="current-password" textContentType="password" autoCapitalize="none" autoCorrect={false} editable={!busy} secureTextEntry={!showPassword} value={password} onChangeText={setPassword} onSubmitEditing={() => void submit()} returnKeyType="go" placeholder="Nhập mật khẩu" placeholderTextColor={colors.muted} style={[styles.passwordInput, { color: colors.text }]} />
            <Pressable accessibilityRole="button" accessibilityLabel={showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'} accessibilityState={{ selected: showPassword }} onPress={() => setShowPassword(current => !current)} style={({ pressed }) => [styles.reveal, { opacity: pressed ? 0.6 : 1 }]}><Ionicons name={showPassword ? 'eye-off-outline' : 'eye-outline'} size={21} color={colors.brand} /></Pressable>
          </View>
        </View>
        {!!error && <Text accessibilityLiveRegion="polite" style={[styles.error, { color: colors.warning }]}>{error}</Text>}
        <Pressable accessibilityRole="button" accessibilityLabel="Đăng nhập" accessibilityState={{ disabled, busy }} disabled={disabled} onPress={() => void submit()} style={({ pressed }) => [styles.button, { backgroundColor: colors.brand, opacity: disabled || pressed ? 0.6 : 1 }]}>
          {busy ? <ActivityIndicator color={colors.surface} /> : <Text style={[styles.buttonText, { color: colors.surface }]}>Đăng nhập</Text>}
        </Pressable>
        <WebsiteDestination
          colors={colors}
          route={routes.register}
          title="Tạo tài khoản mới"
          description="Đăng ký trên website SkinSyntax, sau đó quay lại đăng nhập bằng cùng email."
          icon="person-add-outline"
        />
        <Text style={[styles.privacy, { color: colors.muted }]}>Mật khẩu không được lưu trong ứng dụng.</Text>
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  screen: { flex: 1 }, content: { width: '100%', maxWidth: 560, alignSelf: 'center', padding: spacing.xl, paddingTop: spacing.xxl, paddingBottom: 40, gap: spacing.md },
  mark: { width: 58, height: 58, alignItems: 'center', justifyContent: 'center', borderRadius: radius.lg }, title: { fontSize: 26, lineHeight: 33, fontWeight: '800' }, description: { fontSize: 14, lineHeight: 21, marginBottom: spacing.sm },
  field: { gap: 7 }, label: { fontSize: 14, fontWeight: '700' }, input: { minHeight: 52, borderWidth: 1, borderRadius: radius.md, paddingHorizontal: 14, paddingVertical: 12, fontSize: 16 },
  passwordRow: { flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderRadius: radius.md }, passwordInput: { flex: 1, minWidth: 0, minHeight: 52, paddingHorizontal: 14, paddingVertical: 12, fontSize: 16 }, reveal: { width: 48, minHeight: 48, alignItems: 'center', justifyContent: 'center' },
  button: { minHeight: 50, alignItems: 'center', justifyContent: 'center', borderRadius: radius.md, marginTop: spacing.sm }, buttonText: { color: '#FFFFFF', fontSize: 15, fontWeight: '800' },
  error: { fontSize: 13, lineHeight: 19 }, privacy: { fontSize: 12, lineHeight: 18, marginTop: spacing.sm },
});
