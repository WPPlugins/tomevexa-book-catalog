(function(){
  function init(root){
    if(root.dataset.ajax!=='1') return;
    const form=root.querySelector('form');
    const results=root.querySelector('[data-tomevexa-results]');
    const loading=root.querySelector('.tomevexa-search__loading');
    if(!form||!results||!loading) return;

    function announceError(){
      results.replaceChildren();
      const message=document.createElement('p');
      message.className='tomevexa-empty';
      message.setAttribute('role','alert');
      message.textContent=TomevexaCatalog.error;
      results.appendChild(message);
      results.focus({preventScroll:true});
      results.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});
    }

    async function load(page){
      const data=new FormData(form);
      data.set('action','tomevexa_catalog_search');
      data.set('nonce',root.dataset.nonce||'');
      data.set('fields',data.get('tomevexa_fields')||'');
      data.set('per_page',data.get('tomevexa_per_page')||'12');
      data.set('layout',data.get('tomevexa_layout')||'grid');
      data.set('columns',data.get('tomevexa_columns')||'4');
      data.set('show',data.get('tomevexa_show')||'');
      data.set('sort',data.get('tomevexa_sort')||'date_desc');
      data.set('paged',String(page||1));
      loading.hidden=false;
      root.setAttribute('aria-busy','true');
      try{
        const response=await fetch(TomevexaCatalog.ajaxUrl,{method:'POST',credentials:'same-origin',body:data});
        const json=await response.json();
        if(!response.ok||!json.success) throw new Error();
        results.innerHTML=json.data.html;
        results.focus({preventScroll:true});
        results.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});
      }catch(e){
        announceError();
      }finally{
        loading.hidden=true;
        root.removeAttribute('aria-busy');
      }
    }

    form.addEventListener('submit',function(event){
      event.preventDefault();
      load(1);
    });
    form.addEventListener('reset',function(){
      window.setTimeout(function(){
        results.replaceChildren();
        const firstField=form.querySelector('input:not([type="hidden"]),select,button');
        if(firstField) firstField.focus();
      },0);
    });
    results.addEventListener('click',function(event){
      const link=event.target.closest('.tomevexa-pagination a');
      if(!link) return;
      event.preventDefault();
      const match=link.href.match(/[?&](?:paged|page)=([0-9]+)/);
      load(match?parseInt(match[1],10):1);
    });
  }
  document.addEventListener('DOMContentLoaded',function(){
    document.querySelectorAll('[data-tomevexa-catalog]').forEach(init);
  });
})();
