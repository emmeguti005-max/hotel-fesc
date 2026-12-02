// Page Object de pedidos del restaurante: tomar el pedido y avanzarlo por la cocina.
export class PedidoPage {
    abrirFormulario() {
        cy.visit('/panel/pedidos/crear');
    }

    tomarEnMostrador({ cliente, cantidad = 1, formaPago = 'efectivo' }) {
        cy.get('select[name=origen]').select('mostrador');
        cy.get('input[name=cliente_nombre]').type(cliente);
        cy.get('input[name^="cantidades["]').first().clear().type(String(cantidad));
        cy.get('select[name=forma_pago]').select(formaPago);

        cy.intercept('POST', '/panel/pedidos').as('crearPedido');
        cy.contains('button', 'Enviar a cocina').click();
        cy.wait('@crearPedido');
    }

    // Avanza un paso desde la ficha del pedido y espera la respuesta del servidor.
    avanzar(boton) {
        cy.intercept('POST', '/panel/pedidos/*/avanzar').as('avanzar');
        cy.contains('button', boton).click();
        cy.wait('@avanzar');
    }
}
