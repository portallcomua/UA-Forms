(function(){'use strict';
const uk=window.UAFFront&&UAFFront.language==='uk',t=(en,ua)=>uk?ua:en;
function parseMath(source){
 const tokens=String(source||'').match(/\s*(?:\d+(?:\.\d+)?|[()+\-*/])\s*/g)||[];
 const compact=tokens.join('').replace(/\s/g,'');
 if(compact!==String(source||'').replace(/\s/g,''))throw new Error('Invalid formula');
 let i=0;
 function atom(){let t=tokens[i++];if(!t)throw new Error('Unexpected end');t=t.trim();if(t==='('){let v=expr();if((tokens[i++]||'').trim()!==')')throw new Error('Missing )');return v;}if(t==='-')return -atom();if(t==='+')return atom();if(/^\d/.test(t))return Number(t);throw new Error('Invalid value');}
 function term(){let v=atom();while(i<tokens.length&&['*','/'].includes(tokens[i].trim())){let op=tokens[i++].trim(),n=atom();v=op==='*'?v*n:v/n;}return v;}
 function expr(){let v=term();while(i<tokens.length&&['+','-'].includes(tokens[i].trim())){let op=tokens[i++].trim(),n=term();v=op==='+'?v+n:v-n;}return v;}
 const result=expr();if(i!==tokens.length||!Number.isFinite(result))throw new Error('Invalid result');return result;
}
function setupWizard(form){
 const grid=form.querySelector('.uaf-form-grid');if(!grid||!grid.querySelector('[data-page-break]'))return;
 const pages=[document.createElement('div')];pages[0].className='uaf-form-page';
 Array.from(grid.children).forEach(node=>{if(node.matches('[data-page-break]')){const page=document.createElement('div');page.className='uaf-form-page';pages.push(page);}else pages[pages.length-1].appendChild(node);});
 if(pages.length>1&&!pages[pages.length-1].children.length)pages.pop();
 grid.replaceChildren(...pages);
 const nav=document.createElement('div');nav.className='uaf-page-nav';nav.innerHTML='<div class="uaf-progress"><span class="uaf-progress-bar"></span></div><button type="button" class="uaf-prev">'+t('Back','Назад')+'</button><span class="uaf-page-count"></span><button type="button" class="uaf-next">'+t('Next','Далі')+'</button>';grid.after(nav);
 let current=0;const prev=nav.querySelector('.uaf-prev'),next=nav.querySelector('.uaf-next'),count=nav.querySelector('.uaf-page-count'),bar=nav.querySelector('.uaf-progress-bar');
 function show(){pages.forEach((page,index)=>{page.hidden=index!==current;page.querySelectorAll('input,select,textarea,button').forEach(el=>{el.disabled=index!==current;});});prev.hidden=current===0;next.hidden=current===pages.length-1;count.textContent=t('Step ','Крок ')+(current+1)+t(' of ',' з ')+pages.length;bar.style.width=((current+1)/pages.length*100)+'%';}
 function valid(){const controls=pages[current].querySelectorAll('input,select,textarea');for(const el of controls){if(!el.disabled&&!el.checkValidity()){el.reportValidity();return false;}}return true;}
 prev.addEventListener('click',()=>{if(current>0){current--;show();}});
 next.addEventListener('click',()=>{if(valid()&&current<pages.length-1){current++;show();}});
 form.addEventListener('uaf:prepare',()=>pages.forEach(page=>page.querySelectorAll('input,select,textarea').forEach(el=>el.disabled=false)));
 form.addEventListener('reset',()=>setTimeout(()=>{current=0;show();},0));
 show();
}
function setupCalculator(form){
 form.addEventListener('input',function(){
  form.querySelectorAll('[data-uaf-calculator]').forEach(output=>{
   const formula=output.getAttribute('data-uaf-calculator')||'';
   const expr=formula.replace(/\{([a-zA-Z0-9_-]+)\}/g,(_,key)=>{const field=form.querySelector('[name="uaf_fields['+CSS.escape(key)+']"]');return field?String(Number(field.value)||0):'0';});
   try{const value=parseMath(expr);output.value=String(Math.min(Number(output.max||Infinity),Math.max(Number(output.min||-Infinity),value)));}catch(e){output.value='';}
  });
 });
}
document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('.uaf-form').forEach(form=>{setupWizard(form);setupCalculator(form);}));
document.addEventListener('submit',function(e){
 const f=e.target.closest('.uaf-form');if(!f)return;e.preventDefault();
 f.dispatchEvent(new Event('uaf:prepare'));
 if(window.tinyMCE&&typeof tinyMCE.triggerSave==='function')tinyMCE.triggerSave();
 const b=f.querySelector('.uaf-submit'),m=f.querySelector('.uaf-feedback');b.disabled=true;m.textContent=t('Sending…','Надсилання…');const d=new FormData(f);d.append('action','uaf_submit');
 fetch(UAFFront.ajax,{method:'POST',credentials:'same-origin',body:d}).then(r=>r.json()).then(r=>{m.textContent=r.success?(r.data.message||t('Sent','Надіслано')):(r.data&&r.data.message||t('Could not send','Не вдалося надіслати'));if(r.success)f.reset()}).catch(()=>m.textContent=t('Connection error','Помилка з’єднання')).finally(()=>b.disabled=false);
});
function applyPhoneMask(input){
 const mask=input.getAttribute('data-uaf-phone-mask')||'+38 (099) 999-99-99';
 let digits=(input.value.match(/\d/g)||[]).join('');
 const first=mask.indexOf('9');const prefix=(first>0?(mask.slice(0,first).match(/\d/g)||[]).join(''):'');
 if(prefix&&digits.startsWith(prefix))digits=digits.slice(prefix.length);
 let out='',index=0;
 for(let i=0;i<mask.length;i++){
  if(mask[i]==='9'){if(index>=digits.length)break;out+=digits[index++];}
  else if(index<digits.length||i===0)out+=mask[i];
 }
 input.value=out;
}
document.addEventListener('input',function(e){if(e.target.matches('[data-uaf-phone]'))applyPhoneMask(e.target);});
document.addEventListener('click',function(e){const a=e.target.closest('[data-contact]');if(!a)return;e.preventDefault();const box=a.closest('.uaf-item'),input=box&&box.querySelector('input');if(!input||!input.value)return;const num=input.value.replace(/[^\d+]/g,'');a.href=a.dataset.contact==='viber'?'viber://chat?number='+encodeURIComponent(num):'https://t.me/'+encodeURIComponent(num.replace(/^\+/,''));window.open(a.href,'_blank','noopener');});
})();