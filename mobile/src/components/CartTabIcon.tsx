import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { mobileApiRequest, type CustomerCart } from '@/src/services/mobileApi';
export function CartTabIcon({ color, focused }: { color: string; focused: boolean }) {
  const { user } = useMobileAuth();
  const [count, setCount] = useState(0);
  useEffect(() => {
    let active = true;
    if (!user) { setCount(0); return; }
    if (!focused) return;
    void mobileApiRequest<{ cart: CustomerCart }>('cart.get').then(result => { if (active) setCount(result.cart.item_count); }).catch(() => { if (active) setCount(0); });
    return () => { active = false; };
  }, [user, focused]);
  return <View><Ionicons name={focused ? 'bag' : 'bag-outline'} color={color} size={24} />{count > 0 && <View accessibilityLabel={`${count} sản phẩm trong giỏ`} style={{ position: 'absolute', top: -5, right: -12, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: '#2D5A27', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 }}><Text style={{ fontSize: 10, color: '#FFF', fontWeight: '800' }}>{count > 99 ? '99+' : count}</Text></View>}</View>;
}
