@include('hotspot.partials.extras', ['brand' => $brand])
<p id="message" class="hs-msg" role="status" aria-live="polite"></p>
<footer class="hs-foot">
  @if(!empty($brand['facebook']) || !empty($brand['instagram']) || !empty($brand['x']))<div class="hs-social">@if(!empty($brand['facebook']))<a href="{{ $brand['facebook'] }}" rel="noopener">f</a>@endif @if(!empty($brand['x']))<a href="{{ $brand['x'] }}" rel="noopener">𝕏</a>@endif @if(!empty($brand['instagram']))<a href="{{ $brand['instagram'] }}" rel="noopener">◎</a>@endif</div>@endif
  <p class="hs-powered"><span aria-hidden="true">📶</span> Powered by <b>{{ $brand['business_name'] }}</b></p>
  <p class="hs-legal">© {{ date('Y') }} {{ $brand['business_name'] }} · <a href="{{ $brand['terms_url'] }}">Terms</a> · <a href="/isp/privacy">Privacy</a>@if(empty($whiteLabel))<span> · RemitOva Kenya</span>@endif</p>
</footer>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();window.__hxInstall=e});window.addEventListener('load',function(){var go=function(){var s=document.createElement('script');s.src='{{ \App\Support\PortalAssets::url('hotspot-ext.js') }}';s.defer=true;document.head.appendChild(s)};if(window.requestIdleCallback){window.requestIdleCallback(go,{timeout:1500})}else{setTimeout(go,300)}});</script>
</body>
</html>
