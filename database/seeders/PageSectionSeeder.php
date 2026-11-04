<?php

namespace Database\Seeders;

use App\Models\PageSection;
use Illuminate\Database\Seeder;

class PageSectionSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            [
                'key'           => 'hero',
                'label'         => 'Hero — Main Banner',
                'position'      => 'before_products',
                'display_order' => 10,
                'content'       => <<<'HTML'
<section class="relative min-h-screen flex items-center justify-center pt-28 pb-16 px-6 overflow-hidden">
  <div class="absolute inset-0 pointer-events-none">
    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[800px] h-[800px] rounded-full opacity-[0.07]" style="background:radial-gradient(circle,#fff 0%,transparent 65%);filter:blur(80px)"></div>
    <div class="absolute inset-0 opacity-[0.025]" style="background-image:linear-gradient(rgba(255,255,255,0.8) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,0.8) 1px,transparent 1px);background-size:64px 64px"></div>
  </div>
  <div class="relative z-10 max-w-5xl mx-auto text-center">
    <div class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/5 px-4 py-1.5 text-xs font-semibold uppercase tracking-widest text-white/60 mb-8">
      <span class="h-1.5 w-1.5 rounded-full bg-white animate-pulse inline-block"></span>
      Now Brewing · Premium Coffee
    </div>
    <h1 class="text-6xl sm:text-7xl md:text-8xl font-black leading-none tracking-tight mb-6">
      <span class="block text-white">SAVOR</span>
      <span class="block text-white/25">EVERY</span>
      <span class="block text-white text-3xl sm:text-4xl font-light tracking-[0.5em] mt-2">SIP</span>
    </h1>
    <p class="max-w-xl mx-auto text-lg text-white/45 leading-relaxed mb-10">
      Premium coffee crafted with care — from ethically sourced beans to every carefully pulled shot.
    </p>
    <p class="text-xs uppercase tracking-widest text-white/20">Scroll to discover the full menu</p>
  </div>
</section>
HTML,
            ],
            [
                'key'           => 'star_product',
                'label'         => 'Signature Product Feature',
                'position'      => 'before_products',
                'display_order' => 20,
                'content'       => <<<'HTML'
<section class="py-24 px-6 border-t border-white/8">
  <div class="max-w-5xl mx-auto grid md:grid-cols-2 gap-16 items-center">
    <div class="relative flex items-center justify-center">
      <div class="absolute w-72 h-72 rounded-full opacity-[0.06]" style="background:radial-gradient(circle,#fff,transparent 70%);filter:blur(50px)"></div>
      <div class="relative z-10 w-56 h-56 rounded-full border border-white/12 flex items-center justify-center shadow-2xl" style="background:radial-gradient(135deg at 30% 30%,#1a1a1a 0%,#080808 60%)">
        <span class="text-8xl font-black text-white/10 select-none">LC</span>
      </div>
      <div class="absolute top-4 right-8 bg-white text-black text-xs font-black px-3 py-1 rounded-full uppercase tracking-wider rotate-12 shadow-lg">Best Seller</div>
    </div>
    <div>
      <p class="text-white/40 text-xs font-bold uppercase tracking-widest mb-3">Signature Drink</p>
      <h2 class="text-4xl sm:text-5xl font-black mb-5 leading-tight text-white">
        Load Cafe<br><span class="text-white/40">Signature Latte</span>
      </h2>
      <p class="text-white/50 leading-relaxed mb-6">
        Double shot espresso, perfectly steamed milk, and our house blend syrup — crafted fresh to order. Smooth, balanced, and unforgettable in every cup.
      </p>
      <div class="flex flex-wrap gap-3">
        <span class="rounded-full border border-white/15 px-4 py-1.5 text-sm text-white/50">Freshly Pulled</span>
        <span class="rounded-full border border-white/15 px-4 py-1.5 text-sm text-white/50">Double Shot</span>
        <span class="rounded-full border border-white/15 px-4 py-1.5 text-sm text-white/50">Hot or Iced</span>
      </div>
    </div>
  </div>
</section>
HTML,
            ],
            [
                'key'           => 'concept',
                'label'         => 'Our Story',
                'position'      => 'after_products',
                'display_order' => 10,
                'content'       => <<<'HTML'
<section class="py-24 px-6 border-t border-white/8">
  <div class="max-w-5xl mx-auto text-center mb-16">
    <p class="text-white/40 text-xs font-bold uppercase tracking-widest mb-3">Our Story</p>
    <h2 class="text-4xl sm:text-5xl font-black mb-6 leading-tight text-white">
      More Than<br><span class="text-white/40">Just Coffee</span>
    </h2>
    <p class="max-w-2xl mx-auto text-white/45 leading-relaxed text-lg">
      At <strong class="text-white">Load Cafe</strong>, every cup is a ritual. We source premium beans from sustainable farms, brew with precision, and serve with genuine warmth.
    </p>
  </div>
  <div class="max-w-5xl mx-auto grid sm:grid-cols-3 gap-6">
    <div class="rounded-2xl border border-white/8 p-6 text-center hover:border-white/15 transition-colors" style="background:rgba(255,255,255,0.03)">
      <h3 class="font-bold text-white mb-3">Ethically Sourced</h3>
      <p class="text-sm text-white/38 leading-relaxed">Premium beans from certified sustainable farms, selected for quality and flavor.</p>
    </div>
    <div class="rounded-2xl border border-white/8 p-6 text-center hover:border-white/15 transition-colors" style="background:rgba(255,255,255,0.03)">
      <h3 class="font-bold text-white mb-3">Handcrafted Daily</h3>
      <p class="text-sm text-white/38 leading-relaxed">Every drink is prepared fresh by our baristas — no shortcuts, only skill and care.</p>
    </div>
    <div class="rounded-2xl border border-white/8 p-6 text-center hover:border-white/15 transition-colors" style="background:rgba(255,255,255,0.03)">
      <h3 class="font-bold text-white mb-3">Made with Love</h3>
      <p class="text-sm text-white/38 leading-relaxed">Passion poured into every cup, every day — because great coffee deserves great attention.</p>
    </div>
  </div>
</section>
HTML,
            ],
            [
                'key'           => 'tagline',
                'label'         => 'Tagline Banner',
                'position'      => 'after_products',
                'display_order' => 20,
                'content'       => <<<'HTML'
<section class="py-20 px-6 text-center relative overflow-hidden">
  <div class="relative z-10 max-w-3xl mx-auto">
    <p class="text-3xl sm:text-4xl font-black leading-tight text-white mb-4">
      "Life is too short for <span class="text-white/40">bad coffee.</span>"
    </p>
    <div class="w-12 h-px bg-white/20 mx-auto mb-4"></div>
    <p class="text-white/20 text-sm uppercase tracking-widest">Load Cafe · Brewed Fresh Daily</p>
  </div>
</section>
HTML,
            ],
        ];

        foreach ($sections as $data) {
            PageSection::updateOrCreate(['key' => $data['key']], $data);
        }
    }
}
