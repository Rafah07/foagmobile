<!DOCTYPE html>
<html lang="pt-br">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Login</title>

  <link rel="stylesheet" href="./estilo.css?v=50">

  <link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&family=Roboto:wght@400;500&display=swap"
    rel="stylesheet"
  >
</head>

<body>

  <!-- CABEÇALHO -->
  <div class="logo">
    FOAG
  </div>


  <!-- PÁGINA DE LOGIN -->
  <div class="login-page">


    <!-- LADO ESQUERDO -->
    <div class="left-section">

      <img
        src="../img/login.jpeg"
        alt="Imagem de login"
      >

    </div>


    <!-- LADO DIREITO -->
    <div class="right-section">

      <h1>Login</h1>


      <form
        id="form-login"
        method="POST"
        action="processa_login.php"
        autocomplete="on"
      >

        <!-- E-MAIL -->
        <label for="email">
          E-mail:
        </label>

        <input
          type="email"
          id="email"
          name="email"
          required
          autocomplete="username"
          autocorrect="off"
          autocapitalize="none"
          spellcheck="false"
        >


        <!-- SENHA -->
        <label for="senha">
          Senha:
        </label>


        <div class="password-wrapper">

          <input
            type="password"
            id="senha"
            name="senha"
            required
            autocomplete="current-password"
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
                >


          <span
            class="toggle-visibility"
            data-target="senha"
            role="button"
            tabindex="0"
            aria-label="Mostrar ou esconder senha"
          >
            🙈
          </span>

        </div>


        <!-- LINKS -->
        <div class="login-links">

          <a
            href="../cadastro/cadastro.php"
            class="link-cadastro"
          >
            CADASTRE-SE
          </a>


          <a
            href="../mudarsenha/esqueci.php"
            class="link-recuperar"
          >
            ESQUECI MINHA SENHA
          </a>

        </div>


        <!-- BOTÃO -->
        <button type="submit">
          Entrar
        </button>

      </form>

    </div>

  </div>


  <script>

    const emailInput =
      document.getElementById('email');

    const senhaInput =
      document.getElementById('senha');

    const formLogin =
      document.getElementById('form-login');


    /* Não limpar os campos após o carregamento.
       Isso pode apagar credenciais digitadas e interromper o login. */

    /* ==================================================
       MOSTRAR / ESCONDER SENHA
    =================================================== */

    document
      .querySelectorAll(
        '.toggle-visibility'
      )
      .forEach(icon => {


        function alternarSenha() {

          const targetId =
            icon.getAttribute(
              'data-target'
            );


          const input =
            document.getElementById(
              targetId
            );


          if (!input) {
            return;
          }


          const isPassword =
            input.type === 'password';


          input.type =
            isPassword
              ? 'text'
              : 'password';


          icon.textContent =
            isPassword
              ? '🙉'
              : '🙈';

        }


        icon.addEventListener(
          'click',
          alternarSenha
        );


        icon.addEventListener(
          'keydown',
          function (event) {

            if (
              event.key === 'Enter' ||
              event.key === ' '
            ) {

              event.preventDefault();

              alternarSenha();

            }

          }
        );

      });

  </script>

</body>

</html>