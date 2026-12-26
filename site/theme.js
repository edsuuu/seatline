// Carregado logo depois do campo, antes do resto da página, para o tema guardado não piscar.
const light = document.getElementById('light');
light.checked = localStorage.getItem('theme') === 'light';
light.addEventListener('change', () => localStorage.setItem('theme', light.checked ? 'light' : 'dark'));
