# Primeiras tarefas

Cada uma cabe num PR pequeno e diz onde mexer e como saber que terminou. Abra uma issue com o título antes de começar, para ninguém fazer a mesma.

1. **Baixar a reserva para a agenda.** Botão na página da reserva que entrega um arquivo `.ics`. Mexe em `app/Livewire/Booking/Show.php` e na view dela. Pronto quando o arquivo tem início e fim em UTC, com teste numa noite em que o relógio muda.
2. **Exportar o dia em CSV.** Botão em Reservas, só para gerente. Mexe em `app/Livewire/Staff/ReservationsView.php`. Pronto quando a recepção recebe 403 e uma célula que começa com `=` sai escapada.
3. **Copiar o link do cliente.** Ao lado do código QR do grupo, um botão que copia o endereço. Mexe em `resources/views/components/waitlist/code.blade.php` e `resources/js`. Pronto quando funciona por teclado e avisa que copiou.
4. **Imprimir as reservas do dia.** Folha de estilo de impressão para a tabela de Reservas, sem menu nem botões. Mexe em `resources/css/app.css`. Pronto quando a tabela sai em preto no branco e nenhuma linha parte entre duas páginas.
5. **Lembrar a tolerância na página da reserva.** A página já sabe quantos minutos a casa espera; falta dizer antes do horário. Mexe em `resources/views/livewire/booking/show.blade.php`. Pronto quando o texto usa o valor dos ajustes da casa.

Maiores, para quem já conhece o projeto: lembrete por e-mail antes da reserva, interface em outro idioma, recuperação de senha por e-mail.
