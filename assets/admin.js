document.addEventListener('click',function(e){
	var b=e.target.closest('[data-tisc-copy]');
	if(!b){return;}
	var t=document.getElementById(b.getAttribute('data-tisc-copy')),s=document.getElementById('tisc-copied');
	function ok(){s.textContent='Copiado.';}
	function old(){t.focus();t.select();if(document.execCommand('copy')){ok();}else{s.textContent='Selecciona el texto y cópialo con el teclado.';}}
	if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t.value).then(ok,old);}else{old();}
});
