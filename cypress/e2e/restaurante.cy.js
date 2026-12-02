// CP-45 (RF-06). Escenario de aceptación: un pedido de mostrador recorre la cocina
// (recibido -> en preparación -> listo -> despachado -> entregado) y al entregarse
// se emite su factura. Se ejecuta con: npm run suite
import { LoginPage } from '../support/pages/LoginPage';
import { PedidoPage } from '../support/pages/PedidoPage';

describe('Restaurante: del pedido a la factura', () => {
    const login = new LoginPage();
    const pedidos = new PedidoPage();

    beforeEach(() => {
        login.entrarComo('restaurante@hotel.local');
    });

    it('toma el pedido, lo avanza por la cocina y al entregarlo se factura', () => {
        pedidos.abrirFormulario();
        pedidos.tomarEnMostrador({ cliente: 'Cliente E2E', cantidad: 2 });

        cy.contains(/Pedido PED-\d{6} enviado a cocina\./)
            .invoke('text')
            .then((texto) => {
                const codigo = texto.match(/PED-\d{6}/)[0];
                cy.contains('a', codigo).click();
            });

        pedidos.avanzar('Empezar a preparar');
        cy.contains('en preparación').should('be.visible');

        pedidos.avanzar('Marcar listo');
        cy.contains('listo para despachar').should('be.visible');

        pedidos.avanzar('Despachar (lo llevo yo)');
        cy.contains('Quedó registrado quién lo llevó').should('be.visible');

        cy.get('input[name=recibido_por]').type('Cliente E2E');
        pedidos.avanzar('Confirmar entrega');
        cy.contains('Se emitió su factura.').should('be.visible');
    });
});
