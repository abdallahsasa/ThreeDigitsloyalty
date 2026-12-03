<?php

namespace App\Support;

class NotificationTemplates
{
    /**
     * Ready-to-use Wallet Broadcast templates (localized AR/EN).
     *
     * @return array<string, array{label: string, title: string, message: string}>
     */
    public static function broadcast(string $shopName = '', ?string $locale = null): array
    {
        $isAr = ($locale ?? app()->getLocale()) === 'ar';
        $shop = trim($shopName) !== '' ? trim($shopName) : ($isAr ? 'متجرنا' : 'our store');

        return $isAr ? [
            'today_offer' => [
                'label' => '🔥 عرض اليوم (20%)',
                'title' => "عرض اليوم من {$shop}",
                'message' => "عرض خاص اليوم لحاملي بطاقة ولاء {$shop}! استمتع بخصم 20% على طلبك القادم.",
            ],
            'double_stamps' => [
                'label' => '✨ ختم مضاعف',
                'title' => "أختام مضاعفة — {$shop}",
                'message' => "اليوم يوم الأختام المضاعفة في {$shop}! احصل على ختمين مع كل زيارة اليوم.",
            ],
            'miss_you' => [
                'label' => '💛 اشتقنا لك',
                'title' => $shop,
                'message' => "اشتقنا لك في {$shop}! تفضل بزيارتنا اليوم وأكمل أختام بطاقتك نحو مكافأتك المجانية.",
            ],
            'weekend_perk' => [
                'label' => '🎉 عرض نهاية الأسبوع',
                'title' => "عرض الويكند — {$shop}",
                'message' => "عرض نهاية الأسبوع في {$shop}! أظهر بطاقة الولاء عند الكاشير واستمتع بميزة خاصة.",
            ],
            'birthday_treat' => [
                'label' => '🎂 هدية عيد الميلاد',
                'title' => "هدية خاصة من {$shop}",
                'message' => "نحتفل معك في {$shop}! زُرنا هذا الأسبوع للحصول على مفاجأة خاصة لحاملي بطاقة الولاء.",
            ],
            'new_arrival' => [
                'label' => '🆕 وصلنا جديد',
                'title' => "جديد {$shop}",
                'message' => "وصلنا جديدنا اليوم في {$shop}! كن أول من يجربه واجمع ختماً جديداً على بطاقتك.",
            ],
        ] : [
            'today_offer' => [
                'label' => '🔥 Today\'s 20% Offer',
                'title' => "{$shop} — Today Only",
                'message' => "Special offer today for {$shop} loyalty members! Enjoy 20% off your next visit.",
            ],
            'double_stamps' => [
                'label' => '✨ Double Stamps Day',
                'title' => "2x Stamps at {$shop}",
                'message' => "It's Double Stamps Day at {$shop}! Earn 2 stamps on every visit today.",
            ],
            'miss_you' => [
                'label' => '💛 We Miss You',
                'title' => $shop,
                'message' => "We miss you at {$shop}! Stop by today and get closer to unlocking your free reward.",
            ],
            'weekend_perk' => [
                'label' => '🎉 Weekend Treat',
                'title' => "{$shop} Weekend Perk",
                'message' => "Weekend treat at {$shop}! Show your digital loyalty card at checkout for a special perk.",
            ],
            'birthday_treat' => [
                'label' => '🎂 Birthday Treat',
                'title' => "A Treat from {$shop}",
                'message' => "Celebrating with you at {$shop}! Visit us this week for a special member surprise.",
            ],
            'new_arrival' => [
                'label' => '🆕 New Arrival',
                'title' => "New at {$shop}",
                'message' => "Something new just arrived at {$shop}! Be the first to try it and collect your next stamp.",
            ],
        ];
    }

    /**
     * Concise (<= 120 chars for Apple PassKit) nearby lock-screen message templates.
     *
     * @return array<string, array{label: string, message: string}>
     */
    public static function nearby(string $shopName = '', ?string $locale = null): array
    {
        $isAr = ($locale ?? app()->getLocale()) === 'ar';
        $shop = trim($shopName) !== '' ? trim($shopName) : ($isAr ? 'فرعنا' : 'our store');

        return $isAr ? [
            'nearby_stamp' => [
                'label' => '📍 قريب من الفرع',
                'message' => "أنت بالقرب من {$shop}! تفضل الآن وأضف ختماً جديداً لبطاقتك.",
            ],
            'reward_waiting' => [
                'label' => '🎁 مكافأتك بانتظارك',
                'message' => "مكافأتك المجانية قريبة منك في {$shop}! مرّ علينا اليوم.",
            ],
            'walkin_perk' => [
                'label' => '⚡ ترحيب للجوار',
                'message' => "قريب من {$shop}؟ أظهر بطاقتك عند الكاشير واستمتع بترحيب خاص اليوم!",
            ],
            'quick_break' => [
                'label' => '☕ استراحة سريعة',
                'message' => "وقت الاستراحة! نحن على بُعد خطوات منك في {$shop} — بطاقتك جاهزة.",
            ],
            'dont_forget' => [
                'label' => '🔥 لا تنسَ ختمك',
                'message' => "لا تنسَ ختمك اليوم في {$shop}! اضغط هنا لإظهار بطاقة الأختام.",
            ],
        ] : [
            'nearby_stamp' => [
                'label' => '📍 You\'re Nearby',
                'message' => "You're near {$shop}! Stop by now and collect your next stamp.",
            ],
            'reward_waiting' => [
                'label' => '🎁 Reward Waiting',
                'message' => "Your free reward is waiting nearby at {$shop}! Drop in today.",
            ],
            'walkin_perk' => [
                'label' => '⚡ Walk-In Welcome',
                'message' => "Near {$shop}? Show your loyalty pass at the counter for a warm welcome today!",
            ],
            'quick_break' => [
                'label' => '☕ Quick Break',
                'message' => "Time for a quick break! We're steps away at {$shop} — your pass is ready.",
            ],
            'dont_forget' => [
                'label' => '🔥 Don\'t Forget Your Stamp',
                'message' => "Don't forget your stamp at {$shop}! Tap to open your stamp card.",
            ],
        ];
    }

    /**
     * Flat key => message options for Filament Select dropdowns on Branch forms.
     *
     * @return array<string, string>
     */
    public static function nearbySelectOptions(string $shopName = '', ?string $locale = null): array
    {
        $options = [];
        foreach (self::nearby($shopName, $locale) as $key => $item) {
            $options[$key] = "{$item['label']} — {$item['message']}";
        }

        return $options;
    }
}
