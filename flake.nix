{
  inputs = {
    nixpkgs.url = "github:nixos/nixpkgs/nixos-26.11";
    devenv.url = "github:cachix/devenv";
  };
  outputs = { self, nixpkgs, devenv, ... }@ inputs:
    let
      pkgs = import nixpkgs { system = "x86_64-linux"; };
      php = pkgs.php83;

      # Composer 2.2 LTS, as in the Docker images
      composerPhar = pkgs.fetchurl {
        url = "https://getcomposer.org/download/2.2.34/composer.phar";
        sha256 = "sha256-jM2xy3kW2OODgCOIBlMI4vM2Dw2U+WSQ0et6S2A/0+8=";
      };
      composer = pkgs.writeShellScriptBin "composer" ''
        exec ${php}/bin/php ${composerPhar} "$@"
      '';
    in
    {
      devShells.x86_64-linux.default = devenv.lib.mkShell
        {
          inherit inputs pkgs;
          modules = [
            {
              packages = with pkgs; [ mailcatcher ];

              env = {
                DEV_MODE_ENABLED = "";
              };

              languages.php = {
                enable = true;
                package = php;
                packages.composer = composer;
              };

              services.mysql = {
                enable = true;
                # Same version as the production stack
                package = pkgs.mariadb_1011;

                initialDatabases = [
                  { name = "symfony"; }
                ];

                ensureUsers = [
                  {
                    name = "symfony";
                    ensurePermissions = {
                      "symfony.*" = "ALL PRIVILEGES";
                    };
                    password = "symfony";
                  }
                ];
              };
            }
          ];
        };
    };
}
