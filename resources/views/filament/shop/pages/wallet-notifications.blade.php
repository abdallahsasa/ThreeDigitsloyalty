<x-filament-panels::page>
    @php $isAr = app()->getLocale() === 'ar'; @endphp

    <div style="display: grid; gap: 1.5rem; max-width: 820px;">
        @if(in_array($mailMailer, ['log', 'array'], true))
            <div style="padding: 1rem 1.2rem; border-radius: 14px; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); color: #ef4444; font-size: 0.88rem; font-weight: 700; line-height: 1.6;">
                ⚠️ {{ $isAr
                    ? "البريد الإلكتروني متوقف حالياً لأن MAIL_MAILER={$mailMailer} في ملف .env على السيرفر (يُسجَّل في السجلات فقط ولا يُرسل). غيّره إلى MAIL_MAILER=smtp ثم شغّل php artisan config:clear."
                    : "Emails are currently NOT being delivered because MAIL_MAILER={$mailMailer} in your server .env file (writing to log only). Set MAIL_MAILER=smtp and run php artisan config:clear." }}
            </div>
        @endif

        @if($queueConnection === 'database' && $pendingJobs > 0)
            <div style="padding: 1rem 1.2rem; border-radius: 14px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.4); color: #d97706; font-size: 0.88rem; font-weight: 700; line-height: 1.6;">
                ⚠️ {{ $isAr
                    ? "يوجد {$pendingJobs} مهام معلّقة في الطابور لأن QUEUE_CONNECTION=database بدون مشغّل خلفي (queue:work). ضع QUEUE_CONNECTION=sync في ملف .env ليعمل كل شيء فوراً بدون Worker."
                    : "There are {$pendingJobs} queued jobs waiting because QUEUE_CONNECTION=database has no running worker. Set QUEUE_CONNECTION=sync in .env so everything runs immediately without a worker." }}
            </div>
        @endif

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 1rem;">
            <x-filament::section>
                <div style="font-size: 0.84rem; color: #94a3b8;">{{ $isAr ? 'إجمالي بطاقات العملاء' : 'Active Customer Cards' }}</div>
                <div style="font-size: 1.75rem; font-weight: 800; margin-top: 0.25rem;">{{ $totalCards }}</div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.84rem; color: #94a3b8;">{{ $isAr ? 'أجهزة iPhone المسجلة' : 'Apple Wallet Devices' }}</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #a78bfa; margin-top: 0.25rem;">{{ $appleDevices }}</div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.84rem; color: #94a3b8;">{{ $isAr ? 'فروع بموقع GPS (تنبيه القرب)' : 'Geo-Fenced Branches' }}</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #10b981; margin-top: 0.25rem;">{{ $geoBranches }}</div>
            </x-filament::section>
        </div>

        {{-- One-Click Stamp Completion Reminders --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'تذكير إكمال الأختام (تلقائي لكل عميل)' : 'Stamp Completion Reminders (Personalized)' }}
            </x-slot>
            <x-slot name="description">
                {{ $isAr
                    ? 'يرسل لكل عميل لديه بطاقة غير مكتملة رسالة بعدد الأختام المتبقية له (مثلاً: متبقي لك 3 أختام للحصول على قهوتك المجانية).'
                    : 'Sends each customer with an incomplete card a personalized reminder with their remaining stamps (e.g. 3 left for your next free coffee).' }}
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
                <div style="font-size: 0.9rem; color: #64748b;">
                    {{ $isAr ? "عدد البطاقات قيد التجميع حالياً: {$incompleteCards}" : "Cards currently collecting stamps: {$incompleteCards}" }}
                </div>

                <button type="button"
                        wire:click="sendStampReminders"
                        wire:loading.attr="disabled"
                        style="padding: 0.7rem 1.35rem; border-radius: 10px; border: none; background: #10b981; color: #ffffff; font-weight: 700; cursor: pointer;">
                    <span wire:loading.remove wire:target="sendStampReminders">
                        {{ $isAr ? 'إرسال تذكير إكمال الأختام الآن' : 'Send Stamp Reminders Now' }}
                    </span>
                    <span wire:loading wire:target="sendStampReminders">
                        {{ $isAr ? 'جاري الإرسال...' : 'Sending...' }}
                    </span>
                </button>
            </div>
        </x-filament::section>

        {{-- Nearby Lock-Screen Geo-Notifications + Instant Send Button --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'إشعارات القرب من المتجر (Geo-Location)' : 'Nearby Store Lock-Screen Alerts (Geo-Location)' }}
            </x-slot>
            <p style="margin: 0 0 1rem; font-size: 0.9rem; color: #64748b; line-height: 1.7;">
                {{ $isAr
                    ? 'يعمل تنبيه القرب تلقائياً عند اقتراب العميل من فرعك (ضمن 100 متر)، كما يمكنك الضغط على زر "إرسال إشعار القرب الآن" بالأسفل لإرسال رسالة القرب فوراً كإشعار مباشر على شاشة قفل جميع البطاقات المحفوظة (للاختبار أو لدعوة العملاء القريبين).'
                    : 'Nearby alerts trigger automatically within ~100m of your branch, and you can also click "Send Location Notification Now" below to immediately push your branch nearby message to all saved Apple Wallet & Google Wallet passes.' }}
            </p>

            @if($branches->count() > 1)
                <div style="margin-bottom: 0.9rem;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 700; margin-bottom: 0.35rem;">
                        {{ $isAr ? 'اختر الفرع لإرسال رسالة القرب الخاصة به:' : 'Select Branch:' }}
                    </label>
                    <select wire:model.live="selectedBranchId"
                            style="width: 100%; max-width: 380px; padding: 0.6rem 0.85rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.35); background: transparent;">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">
                                {{ $b->name }} — {{ $b->nearby_message ?: ($isAr ? 'رسالة تلقائية' : 'Default message') }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            {{-- Nearby Message Templates + Custom Input --}}
            <div style="margin-bottom: 1rem;">
                <div style="font-size: 0.82rem; font-weight: 700; margin-bottom: 0.45rem; color: #94a3b8;">
                    {{ $isAr ? 'قوالب جاهزة لرسالة القرب (اضغط للاختيار أو اكتب رسالتك الخاصة بالأسفل):' : 'Quick Nearby Message Templates (click to fill, or write your own below):' }}
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 0.45rem; margin-bottom: 0.75rem;">
                    @foreach($nearbyTemplates as $tplKey => $tpl)
                        <button type="button"
                                wire:click="applyNearbyTemplate('{{ $tplKey }}')"
                                style="padding: 0.38rem 0.78rem; border-radius: 999px; border: 1px solid rgba(116, 62, 226, 0.38); background: rgba(116, 62, 226, 0.08); color: inherit; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                            {{ $tpl['label'] }}
                        </button>
                    @endforeach
                </div>

                <label style="display: block; font-size: 0.84rem; font-weight: 700; margin-bottom: 0.35rem;">
                    {{ $isAr ? 'نص رسالة القرب (تُحفظ للفرع وتُرسل فوراً):' : 'Nearby Message Text (saved to branch & pushed now):' }}
                </label>
                <input type="text"
                       wire:model="nearbyMessageText"
                       maxlength="120"
                       placeholder="{{ $isAr ? 'اختر قالباً أعلاه أو اكتب رسالة قرب مخصصة...' : 'Pick a template above or type a custom nearby message...' }}"
                       style="width: 100%; padding: 0.68rem 0.9rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.35); background: transparent;">
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center;">
                <button type="button"
                        wire:click="sendLocationNotification"
                        wire:loading.attr="disabled"
                        style="padding: 0.72rem 1.35rem; border-radius: 10px; border: none; background: linear-gradient(135deg, #743EE2, #3B42D5); color: #ffffff; font-size: 0.88rem; font-weight: 800; cursor: pointer;">
                    <span wire:loading.remove wire:target="sendLocationNotification">
                        📍 {{ $isAr ? 'إرسال إشعار القرب الآن' : 'Send Location Notification Now' }}
                    </span>
                    <span wire:loading wire:target="sendLocationNotification">
                        {{ $isAr ? 'جاري إرسال إشعار القرب...' : 'Sending Location Alert...' }}
                    </span>
                </button>

                <button type="button"
                        wire:click="syncBranchLocations"
                        wire:loading.attr="disabled"
                        style="padding: 0.68rem 1.15rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.35); background: transparent; font-size: 0.84rem; font-weight: 700; cursor: pointer;">
                    <span wire:loading.remove wire:target="syncBranchLocations">
                        🔄 {{ $isAr ? 'مزامنة إحداثيات GPS فقط' : 'Sync GPS Coordinates Only' }}
                    </span>
                    <span wire:loading wire:target="syncBranchLocations">
                        {{ $isAr ? 'جاري المزامنة...' : 'Syncing...' }}
                    </span>
                </button>

                @if($shop)
                    <a href="{{ url("/shop/{$shop->id}/branches") }}"
                       style="display: inline-block; padding: 0.65rem 1.1rem; border-radius: 10px; border: 1px solid rgba(116, 62, 226, 0.35); color: #743EE2; text-decoration: none; font-size: 0.84rem; font-weight: 700;">
                        {{ $isAr ? 'تعديل مواقع الفروع ورسائل القرب' : 'Edit Branches & Nearby Messages' }}
                    </a>
                @endif
            </div>
        </x-filament::section>

        {{-- Custom Broadcast Notification --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'إرسال إشعار مخصص لمحفظة العملاء' : 'Send Custom Wallet Notification' }}
            </x-slot>

            <div style="margin-bottom: 1rem;">
                <div style="font-size: 0.82rem; font-weight: 700; margin-bottom: 0.45rem; color: #94a3b8;">
                    {{ $isAr ? 'قوالب إشعارات جاهزة (اضغط لتعبئة العنوان والرسالة أو اكتب رسالتك الخاصة):' : 'Quick Broadcast Templates (click to fill title & message, or write your own):' }}
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                    @foreach($broadcastTemplates as $tplKey => $tpl)
                        <button type="button"
                                wire:click="applyBroadcastTemplate('{{ $tplKey }}')"
                                style="padding: 0.38rem 0.78rem; border-radius: 999px; border: 1px solid rgba(116, 62, 226, 0.38); background: rgba(116, 62, 226, 0.08); color: inherit; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                            {{ $tpl['label'] }}
                        </button>
                    @endforeach
                </div>
            </div>

            <form wire:submit.prevent="sendBroadcast" style="display: flex; flex-direction: column; gap: 1rem;">
                <div>
                    <label style="display: block; font-size: 0.88rem; font-weight: 700; margin-bottom: 0.4rem;">
                        {{ $isAr ? 'عنوان الإشعار' : 'Notification Title' }}
                    </label>
                    <input type="text"
                           wire:model="titleText"
                           required
                           maxlength="80"
                           style="width: 100%; padding: 0.7rem 0.9rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.3); background: transparent;">
                    @error('titleText') <div style="color: #f87171; font-size: 0.8rem; margin-top: 0.25rem;">{{ $message }}</div> @enderror
                </div>

                <div>
                    <label style="display: block; font-size: 0.88rem; font-weight: 700; margin-bottom: 0.4rem;">
                        {{ $isAr ? 'نص الرسالة' : 'Message' }}
                    </label>
                    <textarea wire:model="messageText"
                              rows="3"
                              required
                              maxlength="240"
                              placeholder="{{ $isAr ? 'مثال: عرض اليوم! خصم 20% لحاملي بطاقة الولاء.' : 'e.g. Today only: 20% off for loyalty card holders!' }}"
                              style="width: 100%; padding: 0.7rem 0.9rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.3); background: transparent;"></textarea>
                    @error('messageText') <div style="color: #f87171; font-size: 0.8rem; margin-top: 0.25rem;">{{ $message }}</div> @enderror
                </div>

                <div>
                    <button type="submit"
                            wire:loading.attr="disabled"
                            style="padding: 0.75rem 1.5rem; border-radius: 10px; border: none; background: #743EE2; color: #ffffff; font-weight: 700; cursor: pointer;">
                        <span wire:loading.remove wire:target="sendBroadcast">
                            {{ $isAr ? 'إرسال الإشعار الآن' : 'Send Wallet Notification' }}
                        </span>
                        <span wire:loading wire:target="sendBroadcast">
                            {{ $isAr ? 'جاري الإرسال...' : 'Sending...' }}
                        </span>
                    </button>
                </div>
            </form>
        </x-filament::section>

        {{-- Live Email Delivery Test & Server Status --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'فحص البريد الإلكتروني وحالة السيرفر (SMTP)' : 'Email Delivery Test & Server Status (SMTP)' }}
            </x-slot>
            <x-slot name="description">
                Mailer: <code>{{ $mailMailer }}</code>
                @if($mailHost) · Host: <code>{{ $mailHost }}</code> @endif
                · Queue: <code>{{ $queueConnection }}</code>
            </x-slot>

            <form wire:submit.prevent="sendTestEmail" style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
                <input type="email"
                       wire:model="testEmail"
                       required
                       dir="ltr"
                       placeholder="you@example.com"
                       style="flex: 1; min-width: 220px; padding: 0.68rem 0.9rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.3); background: transparent;">

                <button type="submit"
                        wire:loading.attr="disabled"
                        style="padding: 0.7rem 1.25rem; border-radius: 10px; border: none; background: #2563eb; color: #ffffff; font-weight: 700; cursor: pointer;">
                    <span wire:loading.remove wire:target="sendTestEmail">
                        ✉️ {{ $isAr ? 'إرسال بريد تجريبي الآن' : 'Send Test Email Now' }}
                    </span>
                    <span wire:loading wire:target="sendTestEmail">
                        {{ $isAr ? 'جاري الفحص...' : 'Testing...' }}
                    </span>
                </button>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
