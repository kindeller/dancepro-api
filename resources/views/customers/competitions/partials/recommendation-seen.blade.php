@push('scripts')
<script>
(() => {
 const cards = [...document.querySelectorAll('[data-recommended-routine]')];
 const pending = new Set(); let timer, saving = false;
 const save = async () => {
  if(saving || !pending.size || document.hidden) return;
  saving=true; const ids=[...pending].slice(0,100);
  try {
   const response=await fetch(@json(route('customer.competitions.recommended.seen', $event)),{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({routines:ids})});
   const result=await response.json(); if(!response.ok) throw Error('Read state not saved');
   const unseen = new Set(result.data.events[@json($event->uuid)] || []);
   for(const id of ids){pending.delete(id);if(!unseen.has(id)){const target=document.querySelector(`[data-recommended-routine="${id}"]`);target?.querySelector('.recommendation-badge')?.remove();target?.removeAttribute('data-recommendation-mark-visible');}}
   document.querySelectorAll('[data-recommendation-count]').forEach(badge=>{const key=badge.dataset.recommendationCount;const count=key==='total'?result.data.total:(result.data.events[key]||[]).length;badge.textContent=count || '';badge.hidden=!count;badge.setAttribute('aria-label',`${count} recommended routines not seen`);});
  } catch(error) { /* Keep unread markers until the server confirms the view. */ }
  finally {saving=false;if(pending.size)timer=setTimeout(save,5000);}
 };
 const observer=new IntersectionObserver(entries=>{if(document.hidden)return;for(const entry of entries){if(entry.isIntersecting && (entry.target.querySelector('.recommendation-badge') || entry.target.dataset.recommendationMarkVisible==='true')){pending.add(entry.target.dataset.recommendedRoutine);clearTimeout(timer);timer=setTimeout(save,300);}}},{threshold:0.25});
 cards.forEach(card=>observer.observe(card));
 window.addEventListener('pagehide',()=>{if(pending.size)fetch(@json(route('customer.competitions.recommended.seen', $event)),{method:'POST',keepalive:true,credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({routines:[...pending].slice(0,100)})}).catch(()=>{});});
 document.addEventListener('visibilitychange',()=>{if(!document.hidden){cards.forEach(card=>{observer.unobserve(card);observer.observe(card);});if(pending.size)timer=setTimeout(save,300);}});
})();
</script>
@endpush
