import { useFonts } from 'expo-font';
import { DarkTheme, DefaultTheme, ThemeProvider } from '@react-navigation/native';
import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { useEffect } from 'react';
import 'react-native-reanimated';

import { useColorScheme } from '@/components/useColorScheme';
import { MobileAuthProvider } from '@/src/auth/MobileAuthProvider';

export {
  // Catch any errors thrown by the Layout component.
  ErrorBoundary,
} from 'expo-router';

export const unstable_settings = {
  // Ensure that reloading on `/modal` keeps a back button present.
  initialRouteName: '(tabs)',
};

// Prevent the splash screen from auto-hiding before asset loading is complete.
SplashScreen.preventAutoHideAsync();

export default function RootLayout() {
  const [loaded, error] = useFonts({
    SpaceMono: require('../assets/fonts/SpaceMono-Regular.ttf'),
  });

  // Expo Router uses Error Boundaries to catch errors in the navigation tree.
  useEffect(() => {
    if (error) throw error;
  }, [error]);

  useEffect(() => {
    if (loaded) {
      SplashScreen.hideAsync();
    }
  }, [loaded]);

  if (!loaded) {
    return null;
  }

  return <RootLayoutNav />;
}

function RootLayoutNav() {
  const colorScheme = useColorScheme();

  return (
    <MobileAuthProvider>
      <ThemeProvider value={colorScheme === 'dark' ? DarkTheme : DefaultTheme}>
        <Stack screenOptions={{ headerShadowVisible: false, headerTintColor: colorScheme === 'dark' ? '#A1D9B4' : '#2D5A27', headerStyle: { backgroundColor: colorScheme === 'dark' ? '#202D26' : '#FFFFFF' }, headerTitleStyle: { fontSize: 17, fontWeight: '700' }, contentStyle: { backgroundColor: colorScheme === 'dark' ? '#141D19' : '#F9FBF8' } }}>
          <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
          <Stack.Screen name="assistant" options={{ headerShown: false, presentation: 'card' }} />
          <Stack.Screen name="modal" options={{ presentation: 'modal' }} />
          <Stack.Screen name="sign-in" options={{ title: 'Đăng nhập' }} />
          <Stack.Screen name="profile" options={{ title: 'Hồ sơ cá nhân' }} />
          <Stack.Screen name="skin-profile" options={{ title: 'Hồ sơ da' }} />
          <Stack.Screen name="addresses" options={{ title: 'Địa chỉ giao hàng' }} />
          <Stack.Screen name="orders" options={{ title: 'Đơn hàng' }} />
          <Stack.Screen name="favorites" options={{ title: 'Yêu thích' }} />
          <Stack.Screen name="vouchers" options={{ title: 'Ví voucher' }} />
          <Stack.Screen name="loyalty" options={{ title: 'Điểm thành viên' }} />
          <Stack.Screen name="product/[id]" options={{ title: 'Chi tiết sản phẩm' }} />
          <Stack.Screen name="checkout" options={{ title: 'Kiểm tra đơn hàng' }} />
          <Stack.Screen name="saved-routines" options={{ title: 'Routine đã lưu' }} />
          <Stack.Screen name="settings" options={{ title: 'Cài đặt' }} />
          <Stack.Screen name="notifications" options={{ title: 'Thông báo' }} />
          <Stack.Screen name="livestream" options={{ title: 'Livestream' }} />
          <Stack.Screen name="help" options={{ title: 'Hỗ trợ & chính sách' }} />
        </Stack>
      </ThemeProvider>
    </MobileAuthProvider>
  );
}
