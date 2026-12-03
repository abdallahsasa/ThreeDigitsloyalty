<x-filament-panels::page>
    @php $isAr = app()->getLocale() === 'ar'; @endphp

    <div style="display: grid; gap: 1.5rem; max-width: 880px;">
        {{-- Target Scope Selector (All Shops vs Single Shop) --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'تحديد نطاق الإرسال (جميع المتاجر أو متجر محدد)' : 'Target Scope (All Shops or Specific Shop)' }}
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem;">
                <select wire:model.live="selectedShopId"
                        style="flex: 1; min-width: 260px; padding: 0.7rem 0.95rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.35); background: transparent; font-weight: 700;">
                    <option value="all">
                        🌐 {{ $isAr ? 'جميع المتاجر النشطة (' . $shops->where('status', 'active')->count() . ')' : 'All Active Shops (' . $shops->where('status', 'active')->count() . ')' }}
                    </option>
                    @foreach($shops as $shopItem)
                        <option value="{{ $shopItem->id }}">
                            🏪 {{ $shopItem->name }} ({{ $shopItem->slug }})
                        </option>
                    @endforeach
                </select>

                <a href="{{ url('/admin/wallet-registrations') }}"
                   style="padding: 0.65rem 1.1rem; border-radius: 10px; border: 1px solid rgba(116, 62, 226, 0.35); color: #743EE2; text-decoration: none; font-size: 0.85rem; font-weight: 700;">
                    📱 {{ $isAr ? 'عرض الأجهزة المسجلة' : 'View Registered Devices' }}
                </a>
            </div>
        </x-filament::section>

        {{-- Live Stats --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 1rem;">
            <x-filament::section>
                <div style="font-size: 0.84rem; color: #94a3b8;">{{ $isAr ? 'إجمالي البطاقات المستهدفة' : 'Target Customer Cards' }}</div>
                <div style="font-size: 1.75rem; font-weight: 800; margin-top: 0.25rem;">{{ $totalCards }}</div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.84rem; color: #94a3b8;">{{ $isAr ? 'أجهزة iPhone المسجلة' : 'Apple Wallet Devices' }}</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #743EE2; margin-top: 0.25rem;">{{ $appleDevices }}</div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.84rem; color: #94a3b8;">{{ $isAr ? 'فروع بموقع GPS' : 'Geo-Fenced Branches' }}</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #10b981; margin-top: 0.25rem;">{{ $geoBranches }}</div>
            </x-filament::section>
        </div>

        {{-- Nearby Location Notification --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'إشعارات القرب من الفروع (Geo-Location)' : 'Nearby Branch Location Notifications' }}
            </x-slot>
            <p style="margin: 0 0 1rem; font-size: 0.9rem; color: #64748b; line-height: 1.7;">
                {{ $isAr
                    ? 'إرسال فوري لرسالة القرب الخاصة بالفرع إلى شاشة قفل البطاقات المحفوظة في Apple Wallet وGoogle Wallet، أو مزامنة إحداثيات GPS.'
                    : 'Immediately push the branch nearby message to saved Apple Wallet & Google Wallet passes, or sync branch GPS pins.' }}
            </p>

            @if($branches->isNotEmpty())
                <div style="margin-bottom: 0.9rem;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 700; margin-bottom: 0.35rem;">
                        {{ $isAr ? 'اختر الفرع:' : 'Select Branch:' }}
                    </label>
                    <select wire:model.live="selectedBranchId"
                            style="width: 100%; max-width: 420px; padding: 0.6rem 0.85rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.35); background: transparent;">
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
                        {{ $isAr ? 'جاري الإرسال...' : 'Sending...' }}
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

                <a href="{{ url('/admin/branches') }}"
                   style="display: inline-block; padding: 0.65rem 1.1rem; border-radius: 10px; border: 1px solid rgba(116, 62, 226, 0.35); color: #743EE2; text-decoration: none; font-size: 0.84rem; font-weight: 700;">
                    {{ $isAr ? 'إدارة الفروع والمواقع' : 'Manage Branches & Pins' }}
                </a>
            </div>
        </x-filament::section>

        {{-- Stamp Completion Reminders --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'تذكير إكمال الأختام' : 'Stamp Completion Reminders' }}
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
                <div style="font-size: 0.9rem; color: #64748b;">
                    {{ $isAr ? "البطاقات غير المكتملة في النطاق المحدد: {$incompleteCards}" : "Incomplete cards in selected scope: {$incompleteCards}" }}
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

        {{-- Custom Broadcast Notification --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'إرسال إشعار مخصص لمحفظة العملاء' : 'Send Custom Wallet Broadcast' }}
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
                              placeholder="{{ $isAr ? 'أدخل نص الإشعار المراد إرساله لحاملي البطاقات...' : 'Enter the notification message to push to pass holders...' }}"
                              style="width: 100%; padding: 0.7rem 0.9rem; border-radius: 10px; border: 1px solid rgba(148,163,184,0.3); background: transparent;"></textarea>
                    @error('messageText') <div style="color: #f87171; font-size: 0.8rem; margin-top: 0.25rem;">{{ $message }}</div> @enderror
                </div>

                <div>
                    <button type="submit"
                            wire:loading.attr="disabled"
                            style="padding: 0.75rem 1.5rem; border-radius: 10px; border: none; background: #743EE2; color: #ffffff; font-weight: 700; cursor: pointer;">
                        <span wire:loading.remove wire:target="sendBroadcast">
                            📣 {{ $isAr ? 'إرسال الإشعار الآن' : 'Send Broadcast Now' }}
                        </span>
                        <span wire:loading wire:target="sendBroadcast">
                            {{ $isAr ? 'جاري الإرسال...' : 'Sending...' }}
                        </span>
                    </button>
                </div>
            </form>
        </x-filament::section>

        {{-- Live Email Delivery Test --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ $isAr ? 'فحص البريد الإلكتروني وحالة السيرفر (SMTP)' : 'Email Delivery Test & Server Status (SMTP)' }}
            </x-slot>
            <x-slot name="description">
                Mailer: <code>{{ $mailMailer }}</code>
                @if($mailHost) · Host: <code>{{ $mailHost }}</code> @endif
                · Queue: <code>{{ $queueConnection }}</code>
                @if($pendingJobs > 0) · Pending Jobs: <code>{{ $pendingJobs }}</code> @endif
            </x-slot>

            <form wire:submit.prevent="sendTestEmail" style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
                <input type="email"
                       wire:model="testEmail"
                       required
                       dir="ltr"
                       placeholder="admin@threedigitsoftware.com"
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
